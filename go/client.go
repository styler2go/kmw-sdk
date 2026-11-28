package kmw

import (
	"context"
	"encoding/json"
	"errors"
	"math/rand/v2"
	"net/http"
	"net/url"
	"os"
	"strings"
	"sync"
	"time"
)

// DefaultBaseURL is the base URL of the Kachelmannwetter API v02.
const DefaultBaseURL = "https://api.kachelmannwetter.com/v02"

// DefaultTimeout is the default per-attempt timeout.
const DefaultTimeout = 10 * time.Second

// APIKeyEnv is the environment variable read by [NewClient] when no API key
// is passed.
const APIKeyEnv = "KACHELMANN_API_KEY"

// Units is the system of units for forecast and current-weather values.
//
//	Quantity       Metric                  Imperial
//	Temperature    °C                      °F
//	Wind speed     m/s (not km/h!)         mph
//	Precipitation  mm                      inch
//	Snow amount    mm water equivalent     inch water equivalent
//	Snow height    m                       inch
//	Altitude       m                       ft
//
// Station observations ignore this setting: they are always metric, with
// wind speeds in knots.
type Units string

const (
	// Metric selects metric units (the default).
	Metric Units = "metric"
	// Imperial selects imperial units.
	Imperial Units = "imperial"
)

func (u Units) validate(name string) error {
	if u != Metric && u != Imperial {
		return invalidArgument("%s must be %q or %q, got %q", name, Metric, Imperial, string(u))
	}
	return nil
}

// RetryConfig controls retries of transient failures: connection errors,
// timeouts, HTTP 429 and HTTP 500, 502, 503 and 504. Retries are disabled by
// default, because the Hobby plan has a daily request limit.
//
// The delay before retry n (counting from 0) is
// min(MaxDelay, MinDelay·2^n) multiplied by a random factor between 0.5 and
// 1. A 429 response with an x-ratelimit-retry-after header waits until that
// time instead, unless it is more than MaxDelay away; then it is not retried.
type RetryConfig struct {
	// Retries is the number of retries after the first attempt.
	Retries int
	// MinDelay is the base delay of the exponential backoff.
	MinDelay time.Duration
	// MaxDelay is the upper bound for a single delay.
	MaxDelay time.Duration
}

// DefaultRetryConfig returns the default retry configuration: no retries,
// MinDelay 500 ms, MaxDelay 10 s. Set Retries to enable retries.
func DefaultRetryConfig() RetryConfig {
	return RetryConfig{Retries: 0, MinDelay: 500 * time.Millisecond, MaxDelay: 10 * time.Second}
}

// Option configures a [Client]. Pass options to [NewClient].
type Option func(*options) error

type options struct {
	apiKey     string
	auth       EnterpriseAuth
	authSet    bool
	units      Units
	baseURL    string
	timeout    time.Duration
	retry      RetryConfig
	headers    map[string]string
	httpClient *http.Client
	transport  http.RoundTripper
}

// WithAPIKey sets the API key. It is sent in the X-API-Key header and never
// in the URL. Without this option the client reads the KACHELMANN_API_KEY
// environment variable.
func WithAPIKey(key string) Option {
	return func(o *options) error {
		o.apiKey = key
		return nil
	}
}

// WithEnterpriseAuth authenticates with HTTP Basic or Bearer credentials
// instead of an API key: pass a [BasicAuth] or a [BearerAuth]. It cannot be
// combined with [WithAPIKey]; the KACHELMANN_API_KEY environment variable is
// ignored.
func WithEnterpriseAuth(auth EnterpriseAuth) Option {
	return func(o *options) error {
		o.auth = auth
		o.authSet = true
		return nil
	}
}

// WithUnits sets the default system of units. Default: [Metric]. Methods
// with a Units option can override it per call.
func WithUnits(units Units) Option {
	return func(o *options) error {
		if err := units.validate("units"); err != nil {
			return err
		}
		o.units = units
		return nil
	}
}

// WithBaseURL sets the API base URL, e.g. for a proxy. Default:
// [DefaultBaseURL]. Trailing slashes are removed.
func WithBaseURL(baseURL string) Option {
	return func(o *options) error {
		trimmed := strings.TrimRight(strings.TrimSpace(baseURL), "/")
		u, err := url.Parse(trimmed)
		if err != nil || (u.Scheme != "http" && u.Scheme != "https") || u.Host == "" {
			return invalidArgument("base URL must be an absolute http or https URL")
		}
		if u.User != nil || u.RawQuery != "" || u.Fragment != "" {
			return invalidArgument("base URL must not contain credentials, a query or a fragment")
		}
		o.baseURL = trimmed
		return nil
	}
}

// WithTimeout sets the timeout of a single attempt, including reading the
// response body. Default: [DefaultTimeout]. Zero disables the timeout; use
// the context to bound the whole call including retries.
func WithTimeout(timeout time.Duration) Option {
	return func(o *options) error {
		if timeout < 0 {
			return invalidArgument("timeout must not be negative")
		}
		o.timeout = timeout
		return nil
	}
}

// WithRetries enables up to n retries with the default delays of
// [DefaultRetryConfig].
func WithRetries(n int) Option {
	return func(o *options) error {
		if n < 0 {
			return invalidArgument("retries must not be negative")
		}
		o.retry = DefaultRetryConfig()
		o.retry.Retries = n
		return nil
	}
}

// WithRetry sets the complete retry configuration. All values are used as
// given; start from [DefaultRetryConfig] to keep the default delays.
func WithRetry(cfg RetryConfig) Option {
	return func(o *options) error {
		if cfg.Retries < 0 {
			return invalidArgument("retries must not be negative")
		}
		if cfg.MinDelay < 0 || cfg.MaxDelay < 0 {
			return invalidArgument("retry delays must not be negative")
		}
		o.retry = cfg
		return nil
	}
}

// WithHeaders adds headers to every request, e.g. a User-Agent or a tracing
// header. X-API-Key and Authorization are ignored: credentials are only set
// through [WithAPIKey] and [WithEnterpriseAuth]. Accept is set per request.
func WithHeaders(headers map[string]string) Option {
	return func(o *options) error {
		if o.headers == nil {
			o.headers = make(map[string]string, len(headers))
		}
		for name, value := range headers {
			switch strings.ToLower(strings.TrimSpace(name)) {
			case "x-api-key", "authorization":
				continue
			}
			o.headers[name] = value
		}
		return nil
	}
}

// WithHTTPClient sets the HTTP client. The client is copied; its Timeout
// also applies, in addition to [WithTimeout]. Default: a client based on
// [http.DefaultTransport].
//
// Credentials are removed from redirects to another host.
func WithHTTPClient(client *http.Client) Option {
	return func(o *options) error {
		if client == nil {
			return invalidArgument("HTTP client must not be nil")
		}
		o.httpClient = client
		return nil
	}
}

// WithTransport sets the RoundTripper of the HTTP client, e.g. for tests,
// logging or a proxy.
func WithTransport(transport http.RoundTripper) Option {
	return func(o *options) error {
		if transport == nil {
			return invalidArgument("transport must not be nil")
		}
		o.transport = transport
		return nil
	}
}

// Client is a client for the Kachelmannwetter API v02. Create it with
// [NewClient]. A Client is safe for concurrent use by multiple goroutines.
type Client struct {
	// Forecast holds the forecast endpoints.
	Forecast *ForecastService
	// Stations holds the weather station endpoints.
	Stations *StationsService
	// Tools holds astronomy and weather symbols.
	Tools *ToolsService
	// Photos holds the experimental community weather photo endpoints.
	Photos *PhotosService
	// Experimental holds endpoints that are not part of the documented API.
	Experimental *Experimental

	baseURL     string
	units       Units
	timeout     time.Duration
	retry       RetryConfig
	headers     map[string]string
	credentials *credentials
	httpClient  *http.Client
	now         func() time.Time
	random      func() float64

	mu        sync.Mutex
	rateLimit *RateLimit
}

// Experimental groups endpoints that power kachelmannwetter.com but are not
// part of the documented API. They may change or disappear without notice.
type Experimental struct {
	// Climate holds the climate time series endpoints.
	Climate *ClimateService
}

// NewClient creates a client. Without [WithAPIKey] or [WithEnterpriseAuth]
// it reads the API key from the KACHELMANN_API_KEY environment variable; if
// that is empty too, only endpoints without authentication work and all
// others return [ErrMissingAPIKey].
//
// Invalid options return an error that wraps [ErrInvalidArgument].
func NewClient(opts ...Option) (*Client, error) {
	o := options{
		units:   Metric,
		baseURL: DefaultBaseURL,
		timeout: DefaultTimeout,
		retry:   DefaultRetryConfig(),
	}
	for _, opt := range opts {
		if opt == nil {
			continue
		}
		if err := opt(&o); err != nil {
			return nil, err
		}
	}
	creds, err := resolveCredentials(o.apiKey, o.auth, o.authSet, func() string { return os.Getenv(APIKeyEnv) })
	if err != nil {
		return nil, err
	}

	c := &Client{
		baseURL:     o.baseURL,
		units:       o.units,
		timeout:     o.timeout,
		retry:       o.retry,
		headers:     o.headers,
		credentials: creds,
		httpClient:  newHTTPClient(o.httpClient, o.transport),
		now:         time.Now,
		random:      rand.Float64,
	}
	c.Forecast = &ForecastService{c: c}
	c.Stations = &StationsService{c: c}
	c.Tools = &ToolsService{c: c}
	c.Photos = &PhotosService{c: c}
	c.Experimental = &Experimental{Climate: &ClimateService{c: c}}
	return c, nil
}

// newHTTPClient copies the given client (or creates one) and makes sure
// credentials never follow a redirect to another host.
func newHTTPClient(base *http.Client, transport http.RoundTripper) *http.Client {
	var hc http.Client
	if base != nil {
		hc = *base
	}
	if transport != nil {
		hc.Transport = transport
	}
	next := hc.CheckRedirect
	hc.CheckRedirect = func(req *http.Request, via []*http.Request) error {
		if len(via) > 0 && !strings.EqualFold(req.URL.Host, via[0].URL.Host) {
			req.Header.Del("X-API-Key")
			req.Header.Del("Authorization")
		}
		if next != nil {
			return next(req, via)
		}
		if len(via) >= 10 {
			return errors.New("stopped after 10 redirects")
		}
		return nil
	}
	return &hc
}

// RateLimit returns the rate-limit headers of the most recent response that
// had any, or nil. The result is a copy.
func (c *Client) RateLimit() *RateLimit {
	c.mu.Lock()
	defer c.mu.Unlock()
	return c.rateLimit.clone()
}

func (c *Client) setRateLimit(rl *RateLimit) {
	c.mu.Lock()
	defer c.mu.Unlock()
	c.rateLimit = rl.clone()
}

// UnitOptions are the options of calls that only take a system of units.
type UnitOptions struct {
	// Units overrides the client's default units for this call.
	Units Units
}

// unitsFor returns the units of a call.
func (c *Client) unitsFor(u Units) (Units, error) {
	if u == "" {
		return c.units, nil
	}
	if err := u.validate("units"); err != nil {
		return "", err
	}
	return u, nil
}

func unitOption(opts *UnitOptions) Units {
	if opts == nil {
		return ""
	}
	return opts.Units
}

// Current returns the current weather at a location, combined from station
// observations, analyses and forecasts. Values are keyed by parameter name;
// which parameters are present depends on the location.
func (c *Client) Current(ctx context.Context, loc Location, opts *UnitOptions) (*CurrentWeather, error) {
	r, units, err := c.currentRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	var out CurrentWeather
	if err := c.getObject(ctx, r, "current weather", &out); err != nil {
		return nil, err
	}
	if out.SystemOfUnits == "" {
		out.SystemOfUnits = units
	}
	return &out, nil
}

// CurrentRaw is like [Client.Current] but returns the response body
// unchanged.
func (c *Client) CurrentRaw(ctx context.Context, loc Location, opts *UnitOptions) (json.RawMessage, error) {
	r, _, err := c.currentRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	return c.getRaw(ctx, r)
}

func (c *Client) currentRequest(loc Location, opts *UnitOptions) (request, Units, error) {
	units, err := c.unitsFor(unitOption(opts))
	if err != nil {
		return request{}, "", err
	}
	path, err := loc.path()
	if err != nil {
		return request{}, "", err
	}
	var q query
	q.add("units", string(units))
	return request{path: "/current" + path, query: q}, units, nil
}
