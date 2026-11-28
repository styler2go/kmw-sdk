package kmw

import (
	"math"
	"net/http"
	"strconv"
	"strings"
	"time"
)

// RateLimit is the rate-limit state reported by the API in its response
// headers. Fields are nil if the header was missing.
//
// The Hobby plan allows 120 requests per minute and 700 requests per day;
// Business Starter allows 250 requests per minute.
type RateLimit struct {
	// Limit is the value of x-ratelimit-limit: the request quota of the
	// current window.
	Limit *int `json:"limit,omitempty"`
	// Remaining is the value of x-ratelimit-remaining: requests left in the
	// current window.
	Remaining *int `json:"remaining,omitempty"`
	// RetryAfter is the value of x-ratelimit-retry-after: when requests are
	// allowed again after hitting the limit.
	RetryAfter *time.Time `json:"retryAfter,omitempty"`
}

func (r *RateLimit) clone() *RateLimit {
	if r == nil {
		return nil
	}
	c := *r
	if r.Limit != nil {
		v := *r.Limit
		c.Limit = &v
	}
	if r.Remaining != nil {
		v := *r.Remaining
		c.Remaining = &v
	}
	if r.RetryAfter != nil {
		v := *r.RetryAfter
		c.RetryAfter = &v
	}
	return &c
}

func parseHeaderInt(value string) *int {
	value = strings.TrimSpace(value)
	if value == "" {
		return nil
	}
	f, err := strconv.ParseFloat(value, 64)
	if err != nil || math.IsInf(f, 0) || math.IsNaN(f) {
		return nil
	}
	n := int(f)
	return &n
}

// parseRetryAfter reads x-ratelimit-retry-after. The API sends an ISO 8601
// timestamp; a plain number of seconds (relative to now) is accepted too.
func parseRetryAfter(value string, now time.Time) *time.Time {
	value = strings.TrimSpace(value)
	if value == "" {
		return nil
	}
	if seconds, err := strconv.ParseFloat(value, 64); err == nil {
		if math.IsInf(seconds, 0) || math.IsNaN(seconds) {
			return nil
		}
		t := now.Add(time.Duration(seconds * float64(time.Second)))
		return &t
	}
	for _, layout := range []string{
		time.RFC3339Nano,
		"2006-01-02T15:04:05.999999999Z0700",
		time.RFC1123,
		time.RFC1123Z,
		time.DateOnly,
	} {
		if t, err := time.Parse(layout, value); err == nil {
			return &t
		}
	}
	return nil
}

// parseRateLimit reads the x-ratelimit-* headers. It returns nil if none of
// them is present.
func parseRateLimit(header http.Header, now time.Time) *RateLimit {
	limit := parseHeaderInt(header.Get("X-Ratelimit-Limit"))
	remaining := parseHeaderInt(header.Get("X-Ratelimit-Remaining"))
	retryAfter := parseRetryAfter(header.Get("X-Ratelimit-Retry-After"), now)
	if limit == nil && remaining == nil && retryAfter == nil {
		return nil
	}
	return &RateLimit{Limit: limit, Remaining: remaining, RetryAfter: retryAfter}
}
