package kmw

import (
	"errors"
	"fmt"
	"strings"
	"time"
)

// ErrInvalidArgument is wrapped by every error about invalid input: an
// invalid client option, coordinates out of range, an unknown time step, an
// empty station ID and so on. These errors are returned before any request
// is sent. Test for them with errors.Is.
var ErrInvalidArgument = errors.New("kmw: invalid argument")

// ErrMissingAPIKey is returned before any network traffic when a request
// needs credentials but none are configured: neither [WithAPIKey], the
// KACHELMANN_API_KEY environment variable nor [WithEnterpriseAuth].
var ErrMissingAPIKey = errors.New("kmw: no API key configured. Pass WithAPIKey to NewClient or set the KACHELMANN_API_KEY environment variable")

// invalidArgument returns an error that wraps [ErrInvalidArgument].
func invalidArgument(format string, args ...any) error {
	return fmt.Errorf("%w: %s", ErrInvalidArgument, fmt.Sprintf(format, args...))
}

// Problem holds the problem details (RFC 7807) the API sends in error
// responses.
type Problem struct {
	Type   string `json:"type,omitempty"`
	Title  string `json:"title,omitempty"`
	Status int    `json:"status,omitempty"`
	Detail string `json:"detail,omitempty"`
	// Instance identifies this occurrence of the problem, if sent.
	Instance string `json:"instance,omitempty"`
}

// APIError is returned when the API answers with a non-2xx status code.
//
// The status-specific errors ([BadRequestError], [AuthenticationError],
// [PermissionDeniedError], [NotFoundError], [RateLimitError] and
// [ServerError]) embed an *APIError and unwrap to it, so
//
//	var apiErr *kmw.APIError
//	errors.As(err, &apiErr)
//
// matches every HTTP error. Other status codes are returned as a plain
// *APIError.
type APIError struct {
	// StatusCode is the HTTP status code.
	StatusCode int
	// Method is the HTTP method of the request.
	Method string
	// URL is the request URL. Credentials are sent in a header and never
	// appear here.
	URL string
	// Problem holds the parsed problem details, if the body contained any
	// (a JSON object with a "title" or "detail" key).
	Problem *Problem
	// Body is the raw response body (at most 1 MiB).
	Body []byte
	// RateLimit holds the rate-limit headers of the failed response, if
	// present.
	RateLimit *RateLimit

	hint string
}

// Error formats the error as
// "GET <url> failed with HTTP <status> (<title>: <detail>). <hint>".
func (e *APIError) Error() string {
	var b strings.Builder
	fmt.Fprintf(&b, "%s %s failed with HTTP %d", e.Method, e.URL, e.StatusCode)
	if e.Problem != nil {
		var parts []string
		for _, part := range []string{e.Problem.Title, e.Problem.Detail} {
			if part != "" {
				parts = append(parts, part)
			}
		}
		if len(parts) > 0 {
			fmt.Fprintf(&b, " (%s)", strings.Join(parts, ": "))
		}
	}
	if e.hint != "" {
		b.WriteString(". ")
		b.WriteString(e.hint)
	}
	return b.String()
}

// BadRequestError is returned for HTTP 400: a parameter is invalid or out of
// bounds.
type BadRequestError struct{ *APIError }

// Unwrap returns the embedded *APIError.
func (e *BadRequestError) Unwrap() error { return e.APIError }

// AuthenticationError is returned for HTTP 401: the API key is missing,
// wrong or expired.
type AuthenticationError struct{ *APIError }

// Unwrap returns the embedded *APIError.
func (e *AuthenticationError) Unwrap() error { return e.APIError }

// PermissionDeniedHint is appended to the message of every
// [PermissionDeniedError].
const PermissionDeniedHint = `Your API key does not cover this request. Keys of some plans (e.g. Hobby, Smart-Home) only work for the API locations set under "Manage API locations" at https://accounts.meteologix.com/subscriptions. Other causes: an endpoint or station outside your plan, or a station search radius above 25 km.`

// PermissionDeniedError is returned for HTTP 403: your subscription does not
// cover this resource. Typical causes: a location or station outside the API
// locations set in the account portal (Hobby plans allow two), an endpoint
// your plan lacks, or a station search radius above 25 km. Problem contains
// the API's explanation; the message contains it too, followed by
// [PermissionDeniedHint].
type PermissionDeniedError struct{ *APIError }

// Unwrap returns the embedded *APIError.
func (e *PermissionDeniedError) Unwrap() error { return e.APIError }

// NotFoundError is returned for HTTP 404: the resource does not exist, e.g.
// an unknown station or weather photo.
type NotFoundError struct{ *APIError }

// Unwrap returns the embedded *APIError.
func (e *NotFoundError) Unwrap() error { return e.APIError }

// RateLimitError is returned for HTTP 429: the per-minute or per-day
// request limit was exceeded.
type RateLimitError struct {
	*APIError
	// RetryAfter is when requests are allowed again, from the
	// x-ratelimit-retry-after header. Zero if unknown.
	RetryAfter time.Time
}

// Unwrap returns the embedded *APIError.
func (e *RateLimitError) Unwrap() error { return e.APIError }

// ServerError is returned for HTTP 5xx: the API had an internal problem.
type ServerError struct{ *APIError }

// Unwrap returns the embedded *APIError.
func (e *ServerError) Unwrap() error { return e.APIError }

// TimeoutError is returned when an attempt did not complete within the
// client's timeout (see [WithTimeout]). A deadline of your own context is
// returned as the context's error instead.
type TimeoutError struct {
	// Timeout is the per-attempt timeout that expired.
	Timeout time.Duration
	// Err is the underlying error.
	Err error
}

func (e *TimeoutError) Error() string {
	return fmt.Sprintf("kmw: request timed out after %s", e.Timeout)
}

// Unwrap returns the underlying error.
func (e *TimeoutError) Unwrap() error { return e.Err }

// ConnectionError is returned when a request failed before a response
// arrived (DNS, TCP, TLS, connection reset, ...). Err holds the cause.
type ConnectionError struct {
	Method string
	// URL is the request URL, without credentials.
	URL string
	Err error
}

func (e *ConnectionError) Error() string {
	return fmt.Sprintf("kmw: %s %s failed: %v", e.Method, e.URL, e.Err)
}

// Unwrap returns the underlying error.
func (e *ConnectionError) Unwrap() error { return e.Err }

// InvalidResponseError is returned when the API answered with 2xx, but the
// body could not be parsed or has an unexpected shape.
type InvalidResponseError struct {
	Message string
	// Err is the underlying parse error, if any.
	Err error
}

func (e *InvalidResponseError) Error() string { return "kmw: " + e.Message }

// Unwrap returns the underlying error.
func (e *InvalidResponseError) Unwrap() error { return e.Err }

// newAPIError maps an HTTP status code to the most specific error type.
func newAPIError(base *APIError) error {
	switch status := base.StatusCode; {
	case status == 400:
		return &BadRequestError{base}
	case status == 401:
		return &AuthenticationError{base}
	case status == 403:
		base.hint = PermissionDeniedHint
		return &PermissionDeniedError{base}
	case status == 404:
		return &NotFoundError{base}
	case status == 429:
		err := &RateLimitError{APIError: base}
		if base.RateLimit != nil && base.RateLimit.RetryAfter != nil {
			err.RetryAfter = *base.RateLimit.RetryAfter
		}
		return err
	case status >= 500:
		return &ServerError{base}
	default:
		return base
	}
}
