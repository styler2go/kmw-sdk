package kmw_test

// This file runs the language-neutral conformance suite in ../conformance
// against the Go SDK. See ../conformance/README.md for the case format.

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"reflect"
	"sort"
	"strconv"
	"strings"
	"sync"
	"testing"
	"time"

	kmw "github.com/styler2go/kmw-sdk/go"
)

const conformanceDir = "../conformance"

// conformanceSkips lists the cases the Go SDK cannot express, with the
// reason. Every other case must pass.
var conformanceSkips = map[string]string{
	"location-lon-lng-conflict": "kmw.Location has a single Lon field, so a location with conflicting lon and lng values cannot be built",
	"enterprise-invalid-3":      "the case omits the Basic auth password; a Go string field cannot be absent, only empty, and an empty password is valid",
}

type conformanceCase struct {
	ID          string           `json:"id"`
	Description string           `json:"description"`
	Client      map[string]any   `json:"client"`
	Call        conformanceCall  `json:"call"`
	Responses   []mockResponse   `json:"responses"`
	Expect      conformanceCheck `json:"expect"`
}

type conformanceCall struct {
	Method string `json:"method"`
	Args   []any  `json:"args"`
}

type mockResponse struct {
	Status       int               `json:"status"`
	Headers      map[string]string `json:"headers"`
	Fixture      string            `json:"fixture"`
	Body         json.RawMessage   `json:"body"`
	Text         *string           `json:"text"`
	NetworkError bool              `json:"networkError"`
}

type expectedRequest struct {
	Origin        string            `json:"origin"`
	Path          string            `json:"path"`
	Query         map[string]string `json:"query"`
	Headers       map[string]string `json:"headers"`
	AbsentHeaders []string          `json:"absentHeaders"`
}

type expectedError struct {
	Type               string         `json:"type"`
	Status             int            `json:"status"`
	Problem            map[string]any `json:"problem"`
	RetryAfter         string         `json:"retryAfter"`
	MessageContains    []string       `json:"messageContains"`
	MessageNotContains []string       `json:"messageNotContains"`
}

type conformanceCheck struct {
	Requests  []expectedRequest `json:"requests"`
	Golden    bool              `json:"golden"`
	Result    json.RawMessage   `json:"result"`
	Error     *expectedError    `json:"error"`
	RateLimit *struct {
		Limit     *int `json:"limit"`
		Remaining *int `json:"remaining"`
	} `json:"rateLimit"`
}

// mockTransport answers requests with the case's responses, in order.
type mockTransport struct {
	t         *testing.T
	responses []mockResponse
	mu        sync.Mutex
	requests  []*http.Request
}

func (m *mockTransport) RoundTrip(req *http.Request) (*http.Response, error) {
	m.mu.Lock()
	defer m.mu.Unlock()
	i := len(m.requests)
	m.requests = append(m.requests, req)
	if i >= len(m.responses) {
		m.t.Errorf("unexpected request %d: %s %s", i+1, req.Method, req.URL)
		return nil, errors.New("conformance: no response left")
	}
	r := m.responses[i]
	if r.NetworkError {
		return nil, errors.New("conformance: simulated network error")
	}
	status := r.Status
	if status == 0 {
		status = http.StatusOK
	}
	header := http.Header{}
	var body []byte
	switch {
	case r.Fixture != "":
		data, err := os.ReadFile(filepath.Join(conformanceDir, "fixtures", r.Fixture+".json"))
		if err != nil {
			m.t.Fatalf("fixture: %v", err)
		}
		body = data
		header.Set("Content-Type", "application/json")
	case r.Body != nil:
		body = r.Body
		header.Set("Content-Type", "application/json")
	case r.Text != nil:
		body = []byte(*r.Text)
	}
	for k, v := range r.Headers {
		header.Set(k, v)
	}
	return &http.Response{
		StatusCode: status,
		Status:     fmt.Sprintf("%d %s", status, http.StatusText(status)),
		Header:     header,
		Body:       io.NopCloser(bytes.NewReader(body)),
		Request:    req,
	}, nil
}

func loadCases(t *testing.T) []conformanceCase {
	t.Helper()
	files, err := filepath.Glob(filepath.Join(conformanceDir, "cases", "*.json"))
	if err != nil || len(files) == 0 {
		t.Fatalf("no conformance cases found in %s: %v", conformanceDir, err)
	}
	sort.Strings(files)
	var all []conformanceCase
	for _, f := range files {
		data, err := os.ReadFile(f)
		if err != nil {
			t.Fatal(err)
		}
		var cases []conformanceCase
		if err := json.Unmarshal(data, &cases); err != nil {
			t.Fatalf("%s: %v", f, err)
		}
		all = append(all, cases...)
	}
	return all
}

func TestConformance(t *testing.T) {
	cases := loadCases(t)
	seen := map[string]bool{}
	for _, tc := range cases {
		if seen[tc.ID] {
			t.Errorf("duplicate case id %q", tc.ID)
		}
		seen[tc.ID] = true
		t.Run(tc.ID, func(t *testing.T) {
			if reason, ok := conformanceSkips[tc.ID]; ok {
				t.Skip(reason)
			}
			runCase(t, tc)
		})
	}
	for id := range conformanceSkips {
		if !seen[id] {
			t.Errorf("skip list names unknown case %q", id)
		}
	}
}

func runCase(t *testing.T, tc conformanceCase) {
	// The environment must not provide a key.
	t.Setenv(kmw.APIKeyEnv, "")
	os.Unsetenv(kmw.APIKeyEnv)

	transport := &mockTransport{t: t, responses: tc.Responses}
	result, err := invoke(tc, transport)

	transport.mu.Lock()
	requests := transport.requests
	transport.mu.Unlock()
	checkRequests(t, tc.Expect.Requests, requests)

	if tc.Expect.Error != nil {
		if err == nil {
			t.Fatalf("expected %s error, got result %v", tc.Expect.Error.Type, result)
		}
		checkError(t, *tc.Expect.Error, err)
		return
	}
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}

	var expected json.RawMessage
	switch {
	case tc.Expect.Golden:
		data, err := os.ReadFile(filepath.Join(conformanceDir, "results", tc.ID+".json"))
		if err != nil {
			t.Fatalf("golden result: %v", err)
		}
		expected = data
	case tc.Expect.Result != nil:
		expected = tc.Expect.Result
	}
	if expected != nil {
		actual, err := json.Marshal(result.value)
		if err != nil {
			t.Fatalf("marshal result: %v", err)
		}
		var want, got any
		if err := json.Unmarshal(expected, &want); err != nil {
			t.Fatal(err)
		}
		if err := json.Unmarshal(actual, &got); err != nil {
			t.Fatal(err)
		}
		for _, diff := range looseDiff("result", want, got) {
			t.Error(diff)
		}
	}

	if rl := tc.Expect.RateLimit; rl != nil {
		got := result.client.RateLimit()
		if got == nil {
			t.Fatal("expected rate limit info, got nil")
		}
		if !equalIntPtr(rl.Limit, got.Limit) || !equalIntPtr(rl.Remaining, got.Remaining) {
			t.Errorf("rate limit: want %v/%v, got %v/%v", deref(rl.Limit), deref(rl.Remaining), deref(got.Limit), deref(got.Remaining))
		}
	}
}

type callResult struct {
	value  any
	client *kmw.Client
}

func invoke(tc conformanceCase, transport http.RoundTripper) (callResult, error) {
	args := tc.Call.Args
	method := tc.Call.Method

	if fn, ok := strings.CutPrefix(method, "units."); ok {
		v, err := callUnits(fn, args)
		return callResult{value: v}, err
	}

	opts, err := clientOptions(tc.Client)
	if err != nil {
		return callResult{}, err
	}
	opts = append(opts, kmw.WithTransport(transport))
	client, err := kmw.NewClient(opts...)
	if err != nil {
		return callResult{}, err
	}
	res := callResult{client: client}
	ctx := context.Background()

	options := map[string]any{}
	if n := len(args); n > 0 {
		if m, ok := args[n-1].(map[string]any); ok && !isLocation(m) {
			options = m
		}
	}
	raw, _ := options["raw"].(bool)
	units := kmw.Units(str(options["units"]))

	var v any
	switch method {
	case "current":
		o := &kmw.UnitOptions{Units: units}
		if raw {
			v, err = client.CurrentRaw(ctx, location(args[0]), o)
		} else {
			v, err = client.Current(ctx, location(args[0]), o)
		}
	case "forecast.standard", "forecast.advanced":
		steps := kmw.ForecastTimeSteps(str(args[1]))
		o := &kmw.UnitOptions{Units: units}
		switch {
		case method == "forecast.standard" && raw:
			v, err = client.Forecast.StandardRaw(ctx, location(args[0]), steps, o)
		case method == "forecast.standard":
			v, err = client.Forecast.Standard(ctx, location(args[0]), steps, o)
		case raw:
			v, err = client.Forecast.AdvancedRaw(ctx, location(args[0]), steps, o)
		default:
			v, err = client.Forecast.Advanced(ctx, location(args[0]), steps, o)
		}
	case "forecast.threeDay":
		o := &kmw.ThreeDayOptions{Units: units, MinDays: integer(options["minDays"]), Model: str(options["model"])}
		if raw {
			v, err = client.Forecast.ThreeDayRaw(ctx, location(args[0]), o)
		} else {
			v, err = client.Forecast.ThreeDay(ctx, location(args[0]), o)
		}
	case "forecast.trend14Days":
		o := &kmw.UnitOptions{Units: units}
		if raw {
			v, err = client.Forecast.Trend14DaysRaw(ctx, location(args[0]), o)
		} else {
			v, err = client.Forecast.Trend14Days(ctx, location(args[0]), o)
		}
	case "stations.search":
		o := &kmw.StationSearchOptions{Radius: number(options["radius"])}
		if raw {
			v, err = client.Stations.SearchRaw(ctx, location(args[0]), o)
		} else {
			v, err = client.Stations.Search(ctx, location(args[0]), o)
		}
	case "stations.latest":
		if raw {
			v, err = client.Stations.LatestRaw(ctx, str(args[0]))
		} else {
			v, err = client.Stations.Latest(ctx, str(args[0]))
		}
	case "stations.observations":
		steps := kmw.ObservationTimeSteps(str(args[1]))
		o := &kmw.ObservationOptions{}
		if th, ok := options["threshold"].(map[string]any); ok {
			o.Threshold = map[string]float64{}
			for k, val := range th {
				o.Threshold[k] = number(val)
			}
		}
		switch {
		case raw:
			v, err = client.Stations.ObservationsRaw(ctx, str(args[0]), steps, o)
		case steps == kmw.Observations10min:
			v, err = client.Stations.Observations(ctx, str(args[0]), o)
		default:
			v, err = client.Stations.Aggregates(ctx, str(args[0]), steps, o)
		}
	case "tools.astronomy":
		if raw {
			v, err = client.Tools.AstronomyRaw(ctx, location(args[0]))
		} else {
			v, err = client.Tools.Astronomy(ctx, location(args[0]))
		}
	case "tools.weatherSymbol":
		v, err = client.Tools.WeatherSymbol(ctx, str(args[0]))
	case "tools.weatherSymbolUrl":
		v, err = client.Tools.WeatherSymbolURL(str(args[0]))
	case "experimental.climate.stations":
		v, err = client.Experimental.Climate.Stations(ctx, str(args[0]))
	case "experimental.climate.search":
		v, err = client.Experimental.Climate.Search(ctx, str(args[0]))
	case "experimental.climate.station":
		v, err = client.Experimental.Climate.Station(ctx, str(args[0]))
	case "experimental.climate.stripes":
		v, err = client.Experimental.Climate.Stripes(ctx, str(args[0]), kmw.ClimateStripesOptions{
			ClimateChartOptions: chartOptions(options),
			By:                  str(options["by"]),
			Season:              str(options["season"]),
		})
	case "experimental.climate.heatmap":
		v, err = client.Experimental.Climate.Heatmap(ctx, str(args[0]), kmw.ClimateHeatmapOptions{
			ClimateChartOptions: chartOptions(options),
			By:                  str(options["by"]),
			Year:                integer(options["year"]),
		})
	case "experimental.climate.spaghetti":
		var years []int
		if list, ok := options["comparedYears"].([]any); ok {
			for _, y := range list {
				years = append(years, integer(y))
			}
		}
		v, err = client.Experimental.Climate.Spaghetti(ctx, str(args[0]), kmw.ClimateSpaghettiOptions{
			ClimateChartOptions: chartOptions(options),
			ComparedYears:       years,
		})
	case "photos.counts":
		v, err = client.Photos.Counts(ctx)
	case "photos.list":
		v, err = client.Photos.List(ctx, kmw.PhotoListOptions{
			From:     str(options["from"]),
			To:       str(options["to"]),
			WindUnit: str(options["windUnit"]),
			Units:    units,
		})
	case "photos.get":
		v, err = client.Photos.Get(ctx, str(args[0]))
	default:
		return res, fmt.Errorf("conformance: unknown method %q", method)
	}
	res.value = v
	return res, err
}

func callUnits(fn string, args []any) (any, error) {
	if fn == "classifyWmoCode" {
		category, ok := kmw.ClassifyWmoCode(number(args[0]))
		if !ok {
			return nil, nil
		}
		return category, nil
	}
	conversions := map[string]func(float64) float64{
		"knotsToKmh":          kmw.KnotsToKmh,
		"knotsToMps":          kmw.KnotsToMps,
		"knotsToMph":          kmw.KnotsToMph,
		"mpsToKmh":            kmw.MpsToKmh,
		"mpsToKnots":          kmw.MpsToKnots,
		"mphToKmh":            kmw.MphToKmh,
		"kmhToMps":            kmw.KmhToMps,
		"celsiusToFahrenheit": kmw.CelsiusToFahrenheit,
		"fahrenheitToCelsius": kmw.FahrenheitToCelsius,
		"mmToInch":            kmw.MmToInch,
		"inchToMm":            kmw.InchToMm,
	}
	convert, ok := conversions[fn]
	if !ok {
		return nil, fmt.Errorf("conformance: unknown unit helper %q", fn)
	}
	v := convert(number(args[0]))
	if len(args) > 1 {
		v = kmw.Round(v, integer(args[1]))
	}
	return v, nil
}

func clientOptions(c map[string]any) ([]kmw.Option, error) {
	var opts []kmw.Option
	key, hasKey := c["apiKey"]
	switch {
	case !hasKey:
		opts = append(opts, kmw.WithAPIKey("test-key-not-real"))
	case key != nil && key != "":
		opts = append(opts, kmw.WithAPIKey(str(key)))
	}
	if a, ok := c["auth"].(map[string]any); ok {
		switch a["type"] {
		case "basic":
			opts = append(opts, kmw.WithEnterpriseAuth(kmw.BasicAuth{Username: str(a["username"]), Password: str(a["password"])}))
		case "bearer":
			opts = append(opts, kmw.WithEnterpriseAuth(kmw.BearerAuth{Token: str(a["token"])}))
		default:
			// An unknown scheme has no Go counterpart; nil is the
			// closest invalid value.
			opts = append(opts, kmw.WithEnterpriseAuth(nil))
		}
	}
	if u, ok := c["units"]; ok {
		opts = append(opts, kmw.WithUnits(kmw.Units(str(u))))
	}
	if r, ok := c["retry"].(map[string]any); ok {
		cfg := kmw.DefaultRetryConfig()
		if v, ok := r["retries"]; ok {
			cfg.Retries = integer(v)
		}
		if v, ok := r["minDelay"]; ok {
			cfg.MinDelay = millis(v)
		}
		if v, ok := r["maxDelay"]; ok {
			cfg.MaxDelay = millis(v)
		}
		opts = append(opts, kmw.WithRetry(cfg))
	}
	if h, ok := c["headers"].(map[string]any); ok {
		headers := map[string]string{}
		for k, v := range h {
			headers[k] = str(v)
		}
		opts = append(opts, kmw.WithHeaders(headers))
	}
	if b, ok := c["baseUrl"]; ok {
		opts = append(opts, kmw.WithBaseURL(str(b)))
	}
	if v, ok := c["timeout"]; ok {
		opts = append(opts, kmw.WithTimeout(millis(v)))
	}
	return opts, nil
}

func chartOptions(o map[string]any) kmw.ClimateChartOptions {
	return kmw.ClimateChartOptions{
		Param:     kmw.ClimateParameter(str(o["param"])),
		Start:     integer(o["start"]),
		End:       integer(o["end"]),
		Reference: str(o["reference"]),
		Type:      str(o["type"]),
	}
}

func isLocation(m map[string]any) bool {
	_, lat := m["lat"]
	return lat
}

// location maps {lat, lon} or {lat, lng}. A missing longitude becomes NaN,
// which the SDK rejects like the TypeScript SDK rejects undefined.
func location(v any) kmw.Location {
	m, _ := v.(map[string]any)
	loc := kmw.Location{Lat: math.NaN(), Lon: math.NaN()}
	if lat, ok := m["lat"].(float64); ok {
		loc.Lat = lat
	}
	if lon, ok := m["lon"].(float64); ok {
		loc.Lon = lon
	} else if lng, ok := m["lng"].(float64); ok {
		loc.Lon = lng
	}
	return loc
}

func str(v any) string {
	s, _ := v.(string)
	return s
}

func number(v any) float64 {
	f, _ := v.(float64)
	return f
}

func integer(v any) int { return int(number(v)) }

func millis(v any) time.Duration {
	return time.Duration(number(v) * float64(time.Millisecond))
}

func equalIntPtr(a, b *int) bool {
	return (a == nil) == (b == nil) && (a == nil || *a == *b)
}

func deref(p *int) any {
	if p == nil {
		return nil
	}
	return *p
}

func checkRequests(t *testing.T, want []expectedRequest, got []*http.Request) {
	t.Helper()
	if len(want) != len(got) {
		urls := make([]string, len(got))
		for i, r := range got {
			urls[i] = r.URL.String()
		}
		t.Errorf("want %d requests, got %d: %v", len(want), len(got), urls)
	}
	for i := 0; i < len(want) && i < len(got); i++ {
		w, r := want[i], got[i]
		if r.Method != http.MethodGet {
			t.Errorf("request %d: method %s", i+1, r.Method)
		}
		origin := w.Origin
		if origin == "" {
			origin = "https://api.kachelmannwetter.com"
		}
		if o := r.URL.Scheme + "://" + r.URL.Host; o != origin {
			t.Errorf("request %d: origin %q, want %q", i+1, o, origin)
		}
		if p := r.URL.EscapedPath(); p != w.Path {
			t.Errorf("request %d: path %q, want %q", i+1, p, w.Path)
		}
		values, err := url.ParseQuery(r.URL.RawQuery)
		if err != nil {
			t.Errorf("request %d: bad query %q: %v", i+1, r.URL.RawQuery, err)
		}
		query := map[string]string{}
		for k, vs := range values {
			if len(vs) != 1 {
				t.Errorf("request %d: query key %q repeated", i+1, k)
			}
			query[k] = vs[0]
		}
		wantQuery := w.Query
		if wantQuery == nil {
			wantQuery = map[string]string{}
		}
		if !reflect.DeepEqual(query, wantQuery) {
			t.Errorf("request %d: query %v, want %v", i+1, query, wantQuery)
		}
		for k, v := range w.Headers {
			if got := r.Header.Get(k); got != v {
				t.Errorf("request %d: header %s = %q, want %q", i+1, k, got, v)
			}
		}
		for _, k := range w.AbsentHeaders {
			if vs := r.Header.Values(k); len(vs) > 0 {
				t.Errorf("request %d: header %s must be absent, got %q", i+1, k, vs)
			}
		}
	}
}

func checkError(t *testing.T, want expectedError, err error) {
	t.Helper()
	var apiErr *kmw.APIError
	isAPI := errors.As(err, &apiErr)
	var ok bool
	switch want.Type {
	case "BadRequest":
		ok = errors.As(err, new(*kmw.BadRequestError))
	case "Authentication":
		ok = errors.As(err, new(*kmw.AuthenticationError))
	case "PermissionDenied":
		ok = errors.As(err, new(*kmw.PermissionDeniedError))
	case "NotFound":
		ok = errors.As(err, new(*kmw.NotFoundError))
	case "RateLimit":
		var rl *kmw.RateLimitError
		ok = errors.As(err, &rl)
		if ok && want.RetryAfter != "" {
			wantTime, perr := time.Parse(time.RFC3339, want.RetryAfter)
			if perr != nil {
				t.Fatal(perr)
			}
			if !rl.RetryAfter.Equal(wantTime) {
				t.Errorf("RetryAfter %v, want %v", rl.RetryAfter, wantTime)
			}
		}
	case "Server":
		ok = errors.As(err, new(*kmw.ServerError))
	case "Api":
		ok = isAPI && !isSpecificAPIError(err)
	case "Connection":
		ok = errors.As(err, new(*kmw.ConnectionError))
	case "Timeout":
		ok = errors.As(err, new(*kmw.TimeoutError))
	case "InvalidResponse":
		ok = errors.As(err, new(*kmw.InvalidResponseError))
	case "MissingApiKey":
		ok = errors.Is(err, kmw.ErrMissingAPIKey)
	case "InvalidArgument":
		ok = errors.Is(err, kmw.ErrInvalidArgument)
	default:
		t.Fatalf("unknown error type %q", want.Type)
	}
	if !ok {
		t.Fatalf("want %s error, got %T: %v", want.Type, err, err)
	}
	if want.Status != 0 {
		if !isAPI || apiErr.StatusCode != want.Status {
			t.Errorf("want status %d, got %v", want.Status, err)
		}
	}
	if want.Problem != nil {
		if !isAPI || apiErr.Problem == nil {
			t.Fatalf("want problem %v, got none", want.Problem)
		}
		data, _ := json.Marshal(apiErr.Problem)
		var got any
		_ = json.Unmarshal(data, &got)
		for _, diff := range looseDiff("problem", any(want.Problem), got) {
			t.Error(diff)
		}
	}
	msg := err.Error()
	for _, s := range want.MessageContains {
		if !strings.Contains(msg, s) {
			t.Errorf("message %q does not contain %q", msg, s)
		}
	}
	for _, s := range want.MessageNotContains {
		if strings.Contains(msg, s) {
			t.Errorf("message %q contains %q", msg, s)
		}
	}
}

func isSpecificAPIError(err error) bool {
	return errors.As(err, new(*kmw.BadRequestError)) ||
		errors.As(err, new(*kmw.AuthenticationError)) ||
		errors.As(err, new(*kmw.PermissionDeniedError)) ||
		errors.As(err, new(*kmw.NotFoundError)) ||
		errors.As(err, new(*kmw.RateLimitError)) ||
		errors.As(err, new(*kmw.ServerError))
}

// looseDiff compares an expected and an actual JSON value as described in
// conformance/README.md: an expected null also matches a missing key,
// extra keys are allowed and numbers are compared by value. In addition, an
// expected numeric string matches the same number, since the Go SDK
// converts numeric strings that the TypeScript SDK passes through.
func looseDiff(path string, want, got any) []string {
	switch w := want.(type) {
	case nil:
		if got != nil {
			return []string{fmt.Sprintf("%s: want null, got %v", path, got)}
		}
	case map[string]any:
		g, ok := got.(map[string]any)
		if !ok {
			return []string{fmt.Sprintf("%s: want object, got %T %v", path, got, got)}
		}
		keys := make([]string, 0, len(w))
		for k := range w {
			keys = append(keys, k)
		}
		sort.Strings(keys)
		var diffs []string
		for _, k := range keys {
			gv, present := g[k]
			if !present {
				if w[k] != nil {
					diffs = append(diffs, fmt.Sprintf("%s.%s: missing, want %v", path, k, w[k]))
				}
				continue
			}
			diffs = append(diffs, looseDiff(path+"."+k, w[k], gv)...)
		}
		return diffs
	case []any:
		g, ok := got.([]any)
		if !ok {
			return []string{fmt.Sprintf("%s: want array, got %T %v", path, got, got)}
		}
		if len(w) != len(g) {
			return []string{fmt.Sprintf("%s: want %d items, got %d", path, len(w), len(g))}
		}
		var diffs []string
		for i := range w {
			diffs = append(diffs, looseDiff(fmt.Sprintf("%s[%d]", path, i), w[i], g[i])...)
		}
		return diffs
	case float64:
		if g, ok := got.(float64); !ok || g != w {
			return []string{fmt.Sprintf("%s: want %v, got %v", path, w, got)}
		}
	case string:
		if g, ok := got.(float64); ok {
			if f, err := strconv.ParseFloat(strings.TrimSpace(w), 64); err == nil && f == g {
				return nil
			}
		}
		if g, ok := got.(string); !ok || g != w {
			return []string{fmt.Sprintf("%s: want %q, got %v", path, w, got)}
		}
	case bool:
		if g, ok := got.(bool); !ok || g != w {
			return []string{fmt.Sprintf("%s: want %v, got %v", path, w, got)}
		}
	}
	return nil
}
