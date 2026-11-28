package kmw

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"io"
	"net"
	"net/http"
	"net/url"
	"strings"
	"time"
)

// maxErrorBody limits how much of an error response is kept.
const maxErrorBody = 1 << 20

// authMode says whether a request sends credentials.
type authMode int

const (
	// authRequired sends the credentials and fails with ErrMissingAPIKey
	// before any network traffic if none are configured.
	authRequired authMode = iota
	// authOptional sends the credentials if some are configured.
	authOptional
	// authNone never sends credentials (public endpoints).
	authNone
)

// request describes one API call.
type request struct {
	path   string
	query  query
	accept string
	auth   authMode
}

// errAttemptTimeout is the cancellation cause of the per-attempt timeout.
var errAttemptTimeout = errors.New("kmw: attempt timed out")

// url returns the absolute URL of a path, without credentials.
func (c *Client) url(path string, q query) string {
	return c.baseURL + path + q.encode()
}

// get sends a GET request with retries and returns the response body.
func (c *Client) get(ctx context.Context, r request) ([]byte, error) {
	if ctx == nil {
		return nil, invalidArgument("context must not be nil")
	}
	for attempt := 0; ; attempt++ {
		body, err := c.attempt(ctx, r)
		if err == nil {
			return body, nil
		}
		if attempt >= c.retry.Retries {
			return nil, err
		}
		delay, ok := retryDelay(err, attempt, c.retry, c.now(), c.random())
		if !ok {
			return nil, err
		}
		if err := sleep(ctx, delay); err != nil {
			return nil, err
		}
	}
}

// sleep waits for d or until ctx is done.
func sleep(ctx context.Context, d time.Duration) error {
	if err := ctx.Err(); err != nil {
		return err
	}
	if d <= 0 {
		return nil
	}
	timer := time.NewTimer(d)
	defer timer.Stop()
	select {
	case <-timer.C:
		return nil
	case <-ctx.Done():
		return ctx.Err()
	}
}

func (c *Client) attempt(ctx context.Context, r request) ([]byte, error) {
	rawURL := c.url(r.path, r.query)
	if err := ctx.Err(); err != nil {
		return nil, err
	}
	if r.auth == authRequired && c.credentials == nil {
		return nil, ErrMissingAPIKey
	}

	attemptCtx := ctx
	if c.timeout > 0 {
		var cancel context.CancelFunc
		attemptCtx, cancel = context.WithTimeoutCause(ctx, c.timeout, errAttemptTimeout)
		defer cancel()
	}

	req, err := http.NewRequestWithContext(attemptCtx, http.MethodGet, rawURL, nil)
	if err != nil {
		return nil, &ConnectionError{Method: http.MethodGet, URL: rawURL, Err: err}
	}
	for name, value := range c.headers {
		req.Header.Set(name, value)
	}
	accept := r.accept
	if accept == "" {
		accept = "application/json"
	}
	req.Header.Set("Accept", accept)
	if r.auth != authNone && c.credentials != nil {
		req.Header.Set(c.credentials.header, c.credentials.value)
	}

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return nil, c.transportError(ctx, attemptCtx, rawURL, err)
	}
	defer resp.Body.Close()

	rateLimit := parseRateLimit(resp.Header, c.now())
	if rateLimit != nil {
		c.setRateLimit(rateLimit)
	}

	if resp.StatusCode < 200 || resp.StatusCode > 299 {
		body, err := io.ReadAll(io.LimitReader(resp.Body, maxErrorBody))
		if err != nil && ctx.Err() != nil {
			return nil, ctx.Err()
		}
		return nil, newAPIError(&APIError{
			StatusCode: resp.StatusCode,
			Method:     http.MethodGet,
			URL:        rawURL,
			Problem:    parseProblem(body),
			Body:       body,
			RateLimit:  rateLimit.clone(),
		})
	}

	body, err := io.ReadAll(resp.Body)
	if err != nil {
		return nil, c.transportError(ctx, attemptCtx, rawURL, err)
	}
	return body, nil
}

// transportError classifies an error that happened before or while the
// response arrived.
func (c *Client) transportError(ctx, attemptCtx context.Context, rawURL string, err error) error {
	if ctxErr := ctx.Err(); ctxErr != nil {
		return ctxErr
	}
	if errors.Is(context.Cause(attemptCtx), errAttemptTimeout) {
		return &TimeoutError{Timeout: c.timeout, Err: err}
	}
	var urlErr *url.Error
	if errors.As(err, &urlErr) {
		err = urlErr.Err
	}
	var netErr net.Error
	if errors.As(err, &netErr) && netErr.Timeout() {
		return &TimeoutError{Timeout: c.timeout, Err: err}
	}
	return &ConnectionError{Method: http.MethodGet, URL: rawURL, Err: err}
}

// parseProblem returns the problem details of an error body: a JSON object
// with a "title" or "detail" key.
func parseProblem(body []byte) *Problem {
	var fields map[string]json.RawMessage
	if err := json.Unmarshal(body, &fields); err != nil || fields == nil {
		return nil
	}
	_, hasTitle := fields["title"]
	_, hasDetail := fields["detail"]
	if !hasTitle && !hasDetail {
		return nil
	}
	text := func(key string) string {
		var s string
		if raw, ok := fields[key]; ok {
			if json.Unmarshal(raw, &s) != nil {
				s = strings.TrimSpace(string(raw))
				if s == "null" {
					s = ""
				}
			}
		}
		return s
	}
	p := &Problem{Type: text("type"), Title: text("title"), Detail: text("detail"), Instance: text("instance")}
	if raw, ok := fields["status"]; ok {
		var n json.Number
		dec := json.NewDecoder(bytes.NewReader(raw))
		dec.UseNumber()
		if dec.Decode(&n) == nil {
			if v, err := n.Int64(); err == nil {
				p.Status = int(v)
			}
		}
	}
	return p
}

// retryableStatus are the 5xx status codes that are retried.
var retryableStatus = map[int]bool{500: true, 502: true, 503: true, 504: true}

// retryDelay returns how long to wait before the next attempt, and false if
// err must not be retried. random is a number in [0, 1).
//
// The backoff is min(MaxDelay, MinDelay·2^attempt) · (0.5 + random/2). A 429
// with x-ratelimit-retry-after waits until that time instead, unless it is
// more than MaxDelay away.
func retryDelay(err error, attempt int, cfg RetryConfig, now time.Time, random float64) (time.Duration, bool) {
	base := float64(cfg.MinDelay)
	for i := 0; i < attempt && base < float64(cfg.MaxDelay); i++ {
		base *= 2
	}
	base = min(base, float64(cfg.MaxDelay))
	backoff := time.Duration(base * (0.5 + random*0.5))

	var rateLimitErr *RateLimitError
	if errors.As(err, &rateLimitErr) {
		if rateLimitErr.RetryAfter.IsZero() {
			return backoff, true
		}
		wait := rateLimitErr.RetryAfter.Sub(now)
		if wait > cfg.MaxDelay {
			return 0, false
		}
		return max(0, wait), true
	}
	var serverErr *ServerError
	if errors.As(err, &serverErr) {
		return backoff, retryableStatus[serverErr.StatusCode]
	}
	var connErr *ConnectionError
	var timeoutErr *TimeoutError
	if errors.As(err, &connErr) || errors.As(err, &timeoutErr) {
		return backoff, true
	}
	return 0, false
}
