package kmw

import (
	"math"
	"slices"
	"strconv"
	"strings"
)

// Location is a geographic position in decimal degrees (WGS 84).
//
// Response types that carry a position (such as [StationInformation]) have a
// Location method, so they can be passed on directly.
type Location struct {
	// Lat is the latitude in decimal degrees, -90 … 90.
	Lat float64 `json:"lat"`
	// Lon is the longitude in decimal degrees, -180 … 180. Map libraries
	// often call it "lng".
	Lon float64 `json:"lon"`
}

// path validates the location and returns "/{lat}/{lon}".
func (l Location) path() (string, error) {
	if math.IsNaN(l.Lat) || math.IsInf(l.Lat, 0) || l.Lat < -90 || l.Lat > 90 {
		return "", invalidArgument("lat must be a number between -90 and 90, got %s", jsNumber(l.Lat))
	}
	if math.IsNaN(l.Lon) || math.IsInf(l.Lon, 0) || l.Lon < -180 || l.Lon > 180 {
		return "", invalidArgument("lon must be a number between -180 and 180, got %s", jsNumber(l.Lon))
	}
	return "/" + jsNumber(l.Lat) + "/" + jsNumber(l.Lon), nil
}

// jsNumber formats a number the way JavaScript's String(number) does, so
// that paths and query values match the other SDKs.
func jsNumber(f float64) string {
	switch {
	case math.IsNaN(f):
		return "NaN"
	case math.IsInf(f, 1):
		return "Infinity"
	case math.IsInf(f, -1):
		return "-Infinity"
	case f == 0:
		return "0"
	}
	abs := math.Abs(f)
	if abs >= 1e-6 && abs < 1e21 {
		return strconv.FormatFloat(f, 'f', -1, 64)
	}
	s := strconv.FormatFloat(f, 'e', -1, 64) // e.g. 1e-07, 1.5e+21
	mantissa, exp, _ := strings.Cut(s, "e")
	sign := exp[0]
	exp = strings.TrimLeft(exp[1:], "0")
	return mantissa + "e" + string(sign) + exp
}

// segment encodes a path segment and rejects empty values.
func segment(value, name string) (string, error) {
	text := strings.TrimSpace(value)
	if text == "" {
		return "", invalidArgument("%s must not be empty", name)
	}
	return encodeURIComponent(text), nil
}

// oneOf returns an error unless value is one of allowed.
func oneOf[T ~string](value T, allowed []T, name string) error {
	if slices.Contains(allowed, value) {
		return nil
	}
	parts := make([]string, len(allowed))
	for i, a := range allowed {
		parts[i] = string(a)
	}
	return invalidArgument("%s must be one of %s, got %q", name, strings.Join(parts, ", "), string(value))
}

// encodeURIComponent escapes like JavaScript's encodeURIComponent.
func encodeURIComponent(s string) string {
	return escape(s, func(c byte) bool {
		return isAlnum(c) || strings.IndexByte("-_.!~*'()", c) >= 0
	}, false)
}

// encodeQueryComponent escapes like URLSearchParams
// (application/x-www-form-urlencoded).
func encodeQueryComponent(s string) string {
	return escape(s, func(c byte) bool {
		return isAlnum(c) || strings.IndexByte("*-._", c) >= 0
	}, true)
}

func isAlnum(c byte) bool {
	return c >= 'a' && c <= 'z' || c >= 'A' && c <= 'Z' || c >= '0' && c <= '9'
}

func escape(s string, keep func(byte) bool, spaceAsPlus bool) string {
	const hex = "0123456789ABCDEF"
	var b strings.Builder
	for i := 0; i < len(s); i++ {
		c := s[i]
		switch {
		case keep(c):
			b.WriteByte(c)
		case c == ' ' && spaceAsPlus:
			b.WriteByte('+')
		default:
			b.WriteByte('%')
			b.WriteByte(hex[c>>4])
			b.WriteByte(hex[c&15])
		}
	}
	return b.String()
}

// query is an ordered list of query parameters.
type query []queryParam

type queryParam struct{ key, value string }

func (q *query) add(key, value string) { *q = append(*q, queryParam{key, value}) }

// addString adds a parameter unless value is empty.
func (q *query) addString(key, value string) {
	if value != "" {
		q.add(key, value)
	}
}

// addNumber adds a parameter unless value is zero.
func (q *query) addNumber(key string, value float64) {
	if value != 0 {
		q.add(key, jsNumber(value))
	}
}

// addInt adds a parameter unless value is zero.
func (q *query) addInt(key string, value int) {
	if value != 0 {
		q.add(key, strconv.Itoa(value))
	}
}

// encode returns "?k=v&…", or "" for an empty query.
func (q query) encode() string {
	if len(q) == 0 {
		return ""
	}
	var b strings.Builder
	for i, p := range q {
		if i == 0 {
			b.WriteByte('?')
		} else {
			b.WriteByte('&')
		}
		b.WriteString(encodeQueryComponent(p.key))
		b.WriteByte('=')
		b.WriteString(encodeQueryComponent(p.value))
	}
	return b.String()
}
