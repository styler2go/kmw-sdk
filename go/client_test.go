package kmw

import (
	"context"
	"errors"
	"fmt"
	"io"
	"math"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

// testKey is a placeholder. Tests never use a real API key.
const testKey = "test-key-not-real"

var testLocation = Location{Lat: 12.5, Lon: -30.25}

const astronomyBody = `{"lat":12.5,"lon":-30.25,"timeZone":"Etc/GMT+2","run":"2030-01-01T00:00:00+00:00","nextFullMoon":"x","nextNewMoon":"y","dailyData":[]}`

// roundTripFunc turns a function into an http.RoundTripper.
type roundTripFunc func(*http.Request) (*http.Response, error)

func (f roundTripFunc) RoundTrip(r *http.Request) (*http.Response, error) { return f(r) }

func respond(status int, body string, header ...string) *http.Response {
	h := http.Header{}
	for i := 0; i+1 < len(header); i += 2 {
		h.Set(header[i], header[i+1])
	}
	return &http.Response{StatusCode: status, Header: h, Body: io.NopCloser(strings.NewReader(body))}
}

// sequence answers with the given responses in order and counts requests.
func sequence(t *testing.T, responses ...*http.Response) (http.RoundTripper, *atomic.Int32) {
	t.Helper()
	var n atomic.Int32
	return roundTripFunc(func(r *http.Request) (*http.Response, error) {
		i := int(n.Add(1)) - 1
		if i >= len(responses) {
			t.Errorf("unexpected request %d to %s", i+1, r.URL)
			return nil, errors.New("no response left")
		}
		if responses[i] == nil {
			return nil, errors.New("simulated network error")
		}
		return responses[i], nil
	}), &n
}

// blocking waits until the request is cancelled.
var blocking = roundTripFunc(func(r *http.Request) (*http.Response, error) {
	<-r.Context().Done()
	return nil, r.Context().Err()
})

func newTestClient(t *testing.T, opts ...Option) *Client {
	t.Helper()
	t.Setenv(APIKeyEnv, "")
	c, err := NewClient(append([]Option{WithAPIKey(testKey)}, opts...)...)
	if err != nil {
		t.Fatal(err)
	}
	return c
}

func TestEnvironmentFallback(t *testing.T) {
	var got string
	capture := roundTripFunc(func(r *http.Request) (*http.Response, error) {
		got = r.Header.Get("X-API-Key")
		return respond(200, astronomyBody), nil
	})

	t.Setenv(APIKeyEnv, "env-key-not-real")
	c, err := NewClient(WithTransport(capture))
	if err != nil {
		t.Fatal(err)
	}
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
		t.Fatal(err)
	}
	if got != "env-key-not-real" {
		t.Errorf("X-API-Key = %q, want the environment value", got)
	}

	c, err = NewClient(WithTransport(capture), WithAPIKey(testKey))
	if err != nil {
		t.Fatal(err)
	}
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
		t.Fatal(err)
	}
	if got != testKey {
		t.Errorf("X-API-Key = %q, want the explicit key", got)
	}

	// Enterprise auth replaces the environment key.
	c, err = NewClient(WithTransport(capture), WithEnterpriseAuth(BearerAuth{Token: "t"}))
	if err != nil {
		t.Fatal(err)
	}
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
		t.Fatal(err)
	}
	if got != "" {
		t.Errorf("X-API-Key = %q, want none with enterprise auth", got)
	}

	t.Setenv(APIKeyEnv, "")
	c, err = NewClient(WithTransport(capture))
	if err != nil {
		t.Fatal(err)
	}
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); !errors.Is(err, ErrMissingAPIKey) {
		t.Errorf("err = %v, want ErrMissingAPIKey", err)
	}
}

func TestTimeout(t *testing.T) {
	c := newTestClient(t, WithTransport(blocking), WithTimeout(20*time.Millisecond))
	start := time.Now()
	_, err := c.Tools.Astronomy(context.Background(), testLocation)
	var timeoutErr *TimeoutError
	if !errors.As(err, &timeoutErr) {
		t.Fatalf("err = %T %v, want *TimeoutError", err, err)
	}
	if timeoutErr.Timeout != 20*time.Millisecond {
		t.Errorf("Timeout = %v", timeoutErr.Timeout)
	}
	if time.Since(start) > 5*time.Second {
		t.Error("timeout took too long")
	}
	if strings.Contains(err.Error(), testKey) {
		t.Error("error message contains the API key")
	}
}

func TestTimeoutIsRetried(t *testing.T) {
	var n atomic.Int32
	transport := roundTripFunc(func(r *http.Request) (*http.Response, error) {
		if n.Add(1) == 1 {
			<-r.Context().Done()
			return nil, r.Context().Err()
		}
		return respond(200, astronomyBody), nil
	})
	c := newTestClient(t, WithTransport(transport), WithTimeout(20*time.Millisecond), WithRetry(RetryConfig{Retries: 1}))
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
		t.Fatal(err)
	}
	if n.Load() != 2 {
		t.Errorf("requests = %d, want 2", n.Load())
	}
}

func TestContextCancellation(t *testing.T) {
	c := newTestClient(t, WithTransport(blocking))
	ctx, cancel := context.WithCancel(context.Background())
	time.AfterFunc(20*time.Millisecond, cancel)
	_, err := c.Tools.Astronomy(ctx, testLocation)
	if !errors.Is(err, context.Canceled) {
		t.Fatalf("err = %T %v, want context.Canceled", err, err)
	}
	var timeoutErr *TimeoutError
	if errors.As(err, &timeoutErr) {
		t.Error("a cancelled context must not be reported as a timeout")
	}

	// An already cancelled context sends nothing.
	transport, n := sequence(t)
	c = newTestClient(t, WithTransport(transport))
	_, err = c.Tools.Astronomy(ctx, testLocation)
	if !errors.Is(err, context.Canceled) || n.Load() != 0 {
		t.Errorf("err = %v, requests = %d", err, n.Load())
	}
}

func TestContextDeadline(t *testing.T) {
	c := newTestClient(t, WithTransport(blocking))
	ctx, cancel := context.WithTimeout(context.Background(), 20*time.Millisecond)
	defer cancel()
	_, err := c.Tools.Astronomy(ctx, testLocation)
	if !errors.Is(err, context.DeadlineExceeded) {
		t.Fatalf("err = %T %v, want context.DeadlineExceeded", err, err)
	}
}

func TestCancellationDuringRetryWait(t *testing.T) {
	transport, n := sequence(t, respond(503, `{"title":"Unavailable"}`))
	c := newTestClient(t, WithTransport(transport), WithRetry(RetryConfig{Retries: 3, MinDelay: time.Hour, MaxDelay: time.Hour}))
	ctx, cancel := context.WithCancel(context.Background())
	time.AfterFunc(20*time.Millisecond, cancel)
	start := time.Now()
	_, err := c.Tools.Astronomy(ctx, testLocation)
	if !errors.Is(err, context.Canceled) {
		t.Fatalf("err = %v, want context.Canceled", err)
	}
	if time.Since(start) > 5*time.Second {
		t.Error("the retry wait ignored the cancellation")
	}
	if n.Load() != 1 {
		t.Errorf("requests = %d, want 1", n.Load())
	}
}

func TestDeadlineDuringRetryWait(t *testing.T) {
	transport, _ := sequence(t, respond(429, `{}`, "X-Ratelimit-Retry-After", "30"))
	c := newTestClient(t, WithTransport(transport), WithRetry(RetryConfig{Retries: 1, MaxDelay: time.Minute}))
	ctx, cancel := context.WithTimeout(context.Background(), 20*time.Millisecond)
	defer cancel()
	_, err := c.Tools.Astronomy(ctx, testLocation)
	if !errors.Is(err, context.DeadlineExceeded) {
		t.Fatalf("err = %v, want context.DeadlineExceeded", err)
	}
}

func TestRetryDelayBackoffBounds(t *testing.T) {
	cfg := RetryConfig{Retries: 10, MinDelay: 500 * time.Millisecond, MaxDelay: 10 * time.Second}
	serverErr := &ServerError{&APIError{StatusCode: 503}}
	now := time.Now()
	for attempt := 0; attempt < 12; attempt++ {
		base := min(float64(cfg.MaxDelay), float64(cfg.MinDelay)*math.Pow(2, float64(attempt)))
		low, ok := retryDelay(serverErr, attempt, cfg, now, 0)
		if !ok {
			t.Fatalf("attempt %d: 503 not retried", attempt)
		}
		high, _ := retryDelay(serverErr, attempt, cfg, now, 0.999999)
		if low != time.Duration(base*0.5) {
			t.Errorf("attempt %d: lowest delay %v, want %v", attempt, low, time.Duration(base*0.5))
		}
		if high > time.Duration(base) || high < time.Duration(base*0.99) {
			t.Errorf("attempt %d: highest delay %v, want about %v", attempt, high, time.Duration(base))
		}
		if high > cfg.MaxDelay {
			t.Errorf("attempt %d: delay %v exceeds MaxDelay", attempt, high)
		}
	}
}

func TestRetryDelayConditions(t *testing.T) {
	cfg := RetryConfig{Retries: 1, MinDelay: time.Second, MaxDelay: 10 * time.Second}
	now := time.Date(2030, 1, 1, 0, 0, 0, 0, time.UTC)
	at := func(d time.Duration) *RateLimitError {
		return &RateLimitError{APIError: &APIError{StatusCode: 429}, RetryAfter: now.Add(d)}
	}
	tests := []struct {
		name  string
		err   error
		want  time.Duration
		retry bool
	}{
		{"429 without retry-after", &RateLimitError{APIError: &APIError{StatusCode: 429}}, 500 * time.Millisecond, true},
		{"429 retry-after within MaxDelay", at(3 * time.Second), 3 * time.Second, true},
		{"429 retry-after equals MaxDelay", at(10 * time.Second), 10 * time.Second, true},
		{"429 retry-after beyond MaxDelay", at(11 * time.Second), 0, false},
		{"429 retry-after passed", at(-time.Minute), 0, true},
		{"500", &ServerError{&APIError{StatusCode: 500}}, 500 * time.Millisecond, true},
		{"502", &ServerError{&APIError{StatusCode: 502}}, 500 * time.Millisecond, true},
		{"504", &ServerError{&APIError{StatusCode: 504}}, 500 * time.Millisecond, true},
		{"501", &ServerError{&APIError{StatusCode: 501}}, 0, false},
		{"400", &BadRequestError{&APIError{StatusCode: 400}}, 0, false},
		{"401", &AuthenticationError{&APIError{StatusCode: 401}}, 0, false},
		{"418", &APIError{StatusCode: 418}, 0, false},
		{"connection", &ConnectionError{Err: errors.New("x")}, 500 * time.Millisecond, true},
		{"timeout", &TimeoutError{Err: errors.New("x")}, 500 * time.Millisecond, true},
		{"invalid response", &InvalidResponseError{Message: "x"}, 0, false},
		{"missing key", ErrMissingAPIKey, 0, false},
		{"cancelled", context.Canceled, 0, false},
	}
	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			got, retry := retryDelay(tt.err, 0, cfg, now, 0)
			if retry != tt.retry {
				t.Fatalf("retry = %v, want %v", retry, tt.retry)
			}
			if retry && got != tt.want {
				t.Errorf("delay = %v, want %v", got, tt.want)
			}
		})
	}
}

func TestParseRetryAfter(t *testing.T) {
	now := time.Date(2030, 1, 1, 12, 0, 0, 0, time.UTC)
	tests := []struct {
		value string
		want  time.Time
		ok    bool
	}{
		{"2030-01-01T12:00:30Z", now.Add(30 * time.Second), true},
		{"2030-01-01T13:00:30+01:00", now.Add(30 * time.Second), true},
		{"2030-01-01T12:00:30.5Z", now.Add(30500 * time.Millisecond), true},
		{"2030-01-01T12:00:30+0000", now.Add(30 * time.Second), true},
		{"Tue, 01 Jan 2030 12:00:30 GMT", now.Add(30 * time.Second), true},
		{"30", now.Add(30 * time.Second), true},
		{" 1.5 ", now.Add(1500 * time.Millisecond), true},
		{"", time.Time{}, false},
		{"soon", time.Time{}, false},
		{"Infinity", time.Time{}, false},
	}
	for _, tt := range tests {
		got := parseRetryAfter(tt.value, now)
		if (got != nil) != tt.ok {
			t.Errorf("%q: got %v, want ok=%v", tt.value, got, tt.ok)
			continue
		}
		if got != nil && !got.Equal(tt.want) {
			t.Errorf("%q: got %v, want %v", tt.value, got, tt.want)
		}
	}
}

func TestRateLimitErrorRetryAfter(t *testing.T) {
	transport, _ := sequence(t, respond(429, `{"title":"Too Many Requests"}`,
		"X-Ratelimit-Limit", "120", "X-Ratelimit-Remaining", "0", "X-Ratelimit-Retry-After", "2030-01-01T00:01:00Z"))
	c := newTestClient(t, WithTransport(transport))
	_, err := c.Tools.Astronomy(context.Background(), testLocation)
	var rl *RateLimitError
	if !errors.As(err, &rl) {
		t.Fatalf("err = %v, want *RateLimitError", err)
	}
	if want := time.Date(2030, 1, 1, 0, 1, 0, 0, time.UTC); !rl.RetryAfter.Equal(want) {
		t.Errorf("RetryAfter = %v", rl.RetryAfter)
	}
	if rl.RateLimit == nil || *rl.RateLimit.Limit != 120 || *rl.RateLimit.Remaining != 0 {
		t.Errorf("RateLimit = %+v", rl.RateLimit)
	}
	var apiErr *APIError
	if !errors.As(err, &apiErr) || apiErr.StatusCode != 429 {
		t.Error("RateLimitError does not unwrap to *APIError")
	}
	want := "GET https://api.kachelmannwetter.com/v02/tools/astronomy/12.5/-30.25 failed with HTTP 429 (Too Many Requests)"
	if err.Error() != want {
		t.Errorf("message = %q, want %q", err.Error(), want)
	}
}

func TestPermissionDeniedMessage(t *testing.T) {
	transport, _ := sequence(t, respond(403, `{"title":"AccessDenied","detail":"No"}`))
	c := newTestClient(t, WithTransport(transport))
	_, err := c.Tools.Astronomy(context.Background(), testLocation)
	want := "GET https://api.kachelmannwetter.com/v02/tools/astronomy/12.5/-30.25 failed with HTTP 403 (AccessDenied: No). " + PermissionDeniedHint
	if err == nil || err.Error() != want {
		t.Errorf("message = %v, want %q", err, want)
	}
}

func TestErrorsNeverContainCredentials(t *testing.T) {
	for _, status := range []int{400, 401, 403, 404, 429, 500, 418} {
		transport, _ := sequence(t, respond(status, `{"title":"T","detail":"D"}`))
		c := newTestClient(t, WithTransport(transport))
		_, err := c.Tools.Astronomy(context.Background(), testLocation)
		if err == nil || strings.Contains(err.Error(), testKey) || strings.Contains(fmt.Sprintf("%+v", err), testKey) {
			t.Errorf("HTTP %d: %v", status, err)
		}
	}
	c := newTestClient(t, WithTransport(roundTripFunc(func(*http.Request) (*http.Response, error) {
		return nil, errors.New("dial failed")
	})))
	_, err := c.Tools.Astronomy(context.Background(), testLocation)
	var connErr *ConnectionError
	if !errors.As(err, &connErr) || strings.Contains(err.Error(), testKey) {
		t.Errorf("connection error: %v", err)
	}
}

func TestRateLimitConcurrency(t *testing.T) {
	var n atomic.Int32
	transport := roundTripFunc(func(*http.Request) (*http.Response, error) {
		i := n.Add(1)
		return respond(200, astronomyBody, "X-Ratelimit-Limit", "700", "X-Ratelimit-Remaining", fmt.Sprint(700-i)), nil
	})
	c := newTestClient(t, WithTransport(transport))
	var wg sync.WaitGroup
	for i := 0; i < 50; i++ {
		wg.Add(2)
		go func() {
			defer wg.Done()
			if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
				t.Error(err)
			}
		}()
		go func() {
			defer wg.Done()
			if rl := c.RateLimit(); rl != nil {
				*rl.Remaining = -1 // a copy: must not affect the client
			}
		}()
	}
	wg.Wait()
	rl := c.RateLimit()
	if rl == nil || *rl.Limit != 700 || *rl.Remaining < 650 || *rl.Remaining > 699 {
		t.Errorf("RateLimit = %+v", rl)
	}
}

func TestRateLimitNilBeforeFirstResponse(t *testing.T) {
	c := newTestClient(t)
	if rl := c.RateLimit(); rl != nil {
		t.Errorf("RateLimit = %+v, want nil", rl)
	}
}

func TestClientOptionValidation(t *testing.T) {
	tests := map[string]Option{
		"units":                WithUnits("kelvin"),
		"negative timeout":     WithTimeout(-time.Second),
		"negative retries":     WithRetries(-1),
		"negative retry delay": WithRetry(RetryConfig{MinDelay: -1}),
		"relative base URL":    WithBaseURL("api.example.invalid/v02"),
		"base URL scheme":      WithBaseURL("ftp://api.example.invalid"),
		"base URL query":       WithBaseURL("https://api.example.invalid/v02?x=1"),
		"base URL user":        WithBaseURL("https://user:pw@api.example.invalid"),
		"nil HTTP client":      WithHTTPClient(nil),
		"nil transport":        WithTransport(nil),
		"nil enterprise auth":  WithEnterpriseAuth(nil),
		"nil *BearerAuth":      WithEnterpriseAuth((*BearerAuth)(nil)),
		"empty bearer token":   WithEnterpriseAuth(BearerAuth{Token: " "}),
		"colon in username":    WithEnterpriseAuth(BasicAuth{Username: "a:b", Password: "secret-1"}),
	}
	for name, opt := range tests {
		t.Run(name, func(t *testing.T) {
			t.Setenv(APIKeyEnv, "")
			_, err := NewClient(opt)
			if !errors.Is(err, ErrInvalidArgument) {
				t.Errorf("err = %v, want ErrInvalidArgument", err)
			}
			if err != nil && strings.Contains(err.Error(), "secret") {
				t.Errorf("message contains a credential: %v", err)
			}
		})
	}
	t.Run("API key and enterprise auth", func(t *testing.T) {
		_, err := NewClient(WithAPIKey(testKey), WithEnterpriseAuth(BearerAuth{Token: "t"}))
		if !errors.Is(err, ErrInvalidArgument) {
			t.Errorf("err = %v", err)
		}
	})
}

func TestBaseURLAndHeaders(t *testing.T) {
	var req *http.Request
	transport := roundTripFunc(func(r *http.Request) (*http.Response, error) {
		req = r
		return respond(200, astronomyBody), nil
	})
	c := newTestClient(t, WithTransport(transport), WithBaseURL("http://localhost:8080/proxy//"),
		WithHeaders(map[string]string{"User-Agent": "kmw-test", "x-api-key": "other", "AUTHORIZATION": "other"}))
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
		t.Fatal(err)
	}
	if got := req.URL.String(); got != "http://localhost:8080/proxy/tools/astronomy/12.5/-30.25" {
		t.Errorf("URL = %s", got)
	}
	if req.Header.Get("User-Agent") != "kmw-test" || req.Header.Get("X-API-Key") != testKey || req.Header.Get("Authorization") != "" {
		t.Errorf("headers = %v", req.Header)
	}
}

func TestCustomHTTPClientIsNotModified(t *testing.T) {
	hc := &http.Client{Transport: roundTripFunc(func(*http.Request) (*http.Response, error) {
		return respond(200, astronomyBody), nil
	})}
	c := newTestClient(t, WithHTTPClient(hc))
	if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
		t.Fatal(err)
	}
	if hc.CheckRedirect != nil {
		t.Error("the caller's http.Client was modified")
	}
}

func TestRedirectToOtherHostDropsCredentials(t *testing.T) {
	var gotKey, gotAuth atomic.Value
	target := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gotKey.Store(r.Header.Get("X-API-Key"))
		gotAuth.Store(r.Header.Get("Authorization"))
		w.Header().Set("Content-Type", "application/json")
		io.WriteString(w, astronomyBody)
	}))
	defer target.Close()
	origin := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		http.Redirect(w, r, target.URL+r.URL.Path, http.StatusFound)
	}))
	defer origin.Close()

	for _, opt := range []Option{WithAPIKey(testKey), WithEnterpriseAuth(BearerAuth{Token: "t"})} {
		t.Setenv(APIKeyEnv, "")
		c, err := NewClient(opt, WithBaseURL(origin.URL))
		if err != nil {
			t.Fatal(err)
		}
		if _, err := c.Tools.Astronomy(context.Background(), testLocation); err != nil {
			t.Fatal(err)
		}
		if gotKey.Load() != "" || gotAuth.Load() != "" {
			t.Errorf("credentials followed the redirect: key=%q auth=%q", gotKey.Load(), gotAuth.Load())
		}
	}
}

func TestNilContext(t *testing.T) {
	c := newTestClient(t)
	//lint:ignore SA1012 testing the nil check
	_, err := c.Tools.Astronomy(nil, testLocation) //nolint:staticcheck
	if !errors.Is(err, ErrInvalidArgument) {
		t.Errorf("err = %v", err)
	}
}

func TestInvalidResponse(t *testing.T) {
	transport, _ := sequence(t, respond(200, "not json"))
	c := newTestClient(t, WithTransport(transport))
	_, err := c.Tools.AstronomyRaw(context.Background(), testLocation)
	var invalid *InvalidResponseError
	if !errors.As(err, &invalid) {
		t.Fatalf("err = %v", err)
	}
	if want := "kmw: GET https://api.kachelmannwetter.com/v02/tools/astronomy/12.5/-30.25 returned a body that is not valid JSON"; err.Error() != want {
		t.Errorf("message = %q", err.Error())
	}
}
