package kmw

import (
	"context"
	"encoding/json"
	"regexp"
)

var symbolPattern = regexp.MustCompile(`^[A-Za-z0-9_-]+$`)

// AstronomyDay holds the sun and moon times of one day. Times are nil if the
// event does not happen (polar day or night).
type AstronomyDay struct {
	// DateTime is the local date.
	DateTime string `json:"dateTime"`
	// Sunrise is the time of sunrise.
	Sunrise *string `json:"sunrise"`
	// Sunset is the time of sunset.
	Sunset *string `json:"sunset"`
	// Transit is when the sun is at its highest point.
	Transit *string `json:"transit"`
	// CivilDawn is the start of civil twilight (sun 6° below the horizon).
	CivilDawn *string `json:"civilDawn"`
	// CivilDusk is the end of civil twilight.
	CivilDusk *string `json:"civilDusk"`
	// NauticalDawn is the start of nautical twilight (sun 12° below the
	// horizon).
	NauticalDawn *string `json:"nauticalDawn"`
	// NauticalDusk is the end of nautical twilight.
	NauticalDusk *string `json:"nauticalDusk"`
	// AstronomicalDawn is the start of astronomical twilight (sun 18° below
	// the horizon).
	AstronomicalDawn *string `json:"astronomicalDawn"`
	// AstronomicalDusk is the end of astronomical twilight.
	AstronomicalDusk *string `json:"astronomicalDusk"`
	// MoonIllumination is the illuminated part of the moon. Unit: % (0–100).
	MoonIllumination float64 `json:"moonIllumination"`
	// MoonPhase is the moon phase: 0 = new moon, 1–49 waxing, 50 = full
	// moon, 51–99 waning.
	MoonPhase float64 `json:"moonPhase"`
	// MoonRise is the time of moonrise.
	MoonRise *string `json:"moonRise"`
	// MoonSet is the time of moonset.
	MoonSet *string `json:"moonSet"`
}

// Astronomy is the response of [ToolsService.Astronomy].
type Astronomy struct {
	// Lat is the latitude used.
	Lat float64 `json:"lat"`
	// Lon is the longitude used.
	Lon float64 `json:"lon"`
	// TimeZone is the IANA time zone of the location.
	TimeZone string `json:"timeZone"`
	// Run is when the values were calculated.
	Run string `json:"run"`
	// NextFullMoon is the time of the next full moon.
	NextFullMoon string `json:"nextFullMoon"`
	// NextNewMoon is the time of the next new moon.
	NextNewMoon string `json:"nextNewMoon"`
	// DailyData holds 14 days, starting today.
	DailyData []AstronomyDay `json:"dailyData"`
}

// ToolsService holds astronomy and weather symbol endpoints. Get it from
// [Client.Tools].
type ToolsService struct{ c *Client }

// Astronomy returns sunrise, sunset, twilight and moon data for the next 14
// days.
func (s *ToolsService) Astronomy(ctx context.Context, loc Location) (*Astronomy, error) {
	r, err := astronomyRequest(loc)
	if err != nil {
		return nil, err
	}
	var out Astronomy
	if err := s.c.getObject(ctx, r, "astronomy", &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// AstronomyRaw is like [ToolsService.Astronomy] but returns the response
// body unchanged.
func (s *ToolsService) AstronomyRaw(ctx context.Context, loc Location) (json.RawMessage, error) {
	r, err := astronomyRequest(loc)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func astronomyRequest(loc Location) (request, error) {
	path, err := loc.path()
	if err != nil {
		return request{}, err
	}
	return request{path: "/tools/astronomy" + path}, nil
}

// WeatherSymbol downloads the SVG markup of a weather symbol, such as
// "partlycloudy_night" (see the WeatherSymbol fields of the forecasts).
// The API key is sent if one is configured; the endpoint also works without
// one (checked live, November 2026).
func (s *ToolsService) WeatherSymbol(ctx context.Context, symbol string) (string, error) {
	path, err := symbolPath(symbol)
	if err != nil {
		return "", err
	}
	body, err := s.c.get(ctx, request{path: path, accept: "image/svg+xml", auth: authOptional})
	if err != nil {
		return "", err
	}
	return string(body), nil
}

// WeatherSymbolURL returns the URL of a weather symbol SVG, e.g. for an
// <img src>. The URL contains no credentials; the endpoint answered without
// an API key in a live test (November 2026).
func (s *ToolsService) WeatherSymbolURL(symbol string) (string, error) {
	path, err := symbolPath(symbol)
	if err != nil {
		return "", err
	}
	return s.c.url(path, nil), nil
}

func symbolPath(symbol string) (string, error) {
	if !symbolPattern.MatchString(symbol) {
		return "", invalidArgument("invalid weather symbol: %q", symbol)
	}
	return "/tools/weatherSymbol/" + symbol + ".svg", nil
}
