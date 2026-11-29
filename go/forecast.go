package kmw

import (
	"context"
	"encoding/json"
)

// ForecastTimeSteps is the resolution of a standard or advanced forecast.
// It also determines how far the forecast reaches.
type ForecastTimeSteps string

const (
	// Forecast1h is hourly, up to 24 hours ahead.
	Forecast1h ForecastTimeSteps = "1h"
	// Forecast3h is every 3 hours, up to 120 hours ahead.
	Forecast3h ForecastTimeSteps = "3h"
	// Forecast6h is every 6 hours, up to 240 hours ahead.
	Forecast6h ForecastTimeSteps = "6h"
)

var forecastTimeSteps = []ForecastTimeSteps{Forecast1h, Forecast3h, Forecast6h}

// ForecastMeta holds the fields shared by all forecast responses.
type ForecastMeta struct {
	// Lat is the latitude used for the forecast.
	Lat float64 `json:"lat"`
	// Lon is the longitude used for the forecast.
	Lon float64 `json:"lon"`
	// Alt is the altitude used for the forecast. Unit: m (metric), ft
	// (imperial).
	Alt *float64 `json:"alt,omitempty"`
	// TimeZone is the IANA time zone of the location, e.g. "Europe/Berlin".
	TimeZone string `json:"timeZone"`
	// SystemOfUnits is the system of units of all values in the response.
	SystemOfUnits Units `json:"systemOfUnits"`
	// Run is the model run the forecast is based on (ISO 8601).
	Run string `json:"run"`
}

// StandardForecastEntry is one time step of the standard parameter package.
//
// Values described as "preceding timespan" cover the interval that ends at
// DateTime and whose length is the requested time step.
type StandardForecastEntry struct {
	// DateTime is the valid time of the values (ISO 8601).
	DateTime string `json:"dateTime"`
	// IsDay reports whether it is daytime at DateTime.
	IsDay bool `json:"isDay"`
	// Temp is the air temperature 2 m above ground. Unit: °C, °F.
	Temp float64 `json:"temp"`
	// Dewpoint is the dew point. Unit: °C, °F.
	Dewpoint *float64 `json:"dewpoint,omitempty"`
	// PressureMsl is the air pressure at mean sea level. Unit: hPa.
	PressureMsl *float64 `json:"pressureMsl,omitempty"`
	// HumidityRelative is the relative humidity. Unit: % (0–100).
	HumidityRelative *float64 `json:"humidityRelative,omitempty"`
	// WindSpeed is the average wind speed over the preceding timespan.
	// Unit: m/s (metric, not km/h; see [MpsToKmh]), mph (imperial).
	WindSpeed *float64 `json:"windSpeed,omitempty"`
	// WindDirection is the direction the wind blows from, in degrees
	// (0 = N, 90 = E, 180 = S, 270 = W).
	WindDirection *float64 `json:"windDirection,omitempty"`
	// WindGust is the wind gust speed over the preceding timespan. Unit:
	// m/s, mph.
	WindGust *float64 `json:"windGust,omitempty"`
	// WindGust3h is the maximum wind gust speed over the last 3 hours.
	// Unit: m/s, mph.
	WindGust3h *float64 `json:"windGust3h,omitempty"`
	// CloudCoverage is the effective cloud coverage over the preceding
	// timespan, in % (0–100). Low clouds weigh more than high clouds.
	CloudCoverage *float64 `json:"cloudCoverage,omitempty"`
	// SunHours is the sunshine duration in the preceding timespan, in
	// hours (0.5 = 30 minutes).
	SunHours *float64 `json:"sunHours,omitempty"`
	// PrecCurrent is the precipitation (rain and snow) in the current time
	// step. Unit: mm, inch.
	PrecCurrent *float64 `json:"precCurrent,omitempty"`
	// Prec6h is the precipitation over the previous 6 hours. Unit: mm,
	// inch.
	Prec6h *float64 `json:"prec6h,omitempty"`
	// SnowAmount is the amount of snow as water equivalent (kg/m²), not a
	// snow depth. Unit: mm water equivalent, inch water equivalent. It covers
	// one time step (the preceding 1, 3 or 6 hours), like PrecCurrent. The
	// spec does not state the window; live data confirm it (six hourly
	// values add up to SnowAmount6h).
	SnowAmount *float64 `json:"snowAmount,omitempty"`
	// SnowHeight is the snow depth on the ground. Unit: m (metric), inch
	// (imperial).
	SnowHeight *float64 `json:"snowHeight,omitempty"`
}

// AdvancedForecastEntry is one time step of the advanced parameter package.
type AdvancedForecastEntry struct {
	StandardForecastEntry
	// TempMin6h is the minimum 2 m temperature in the preceding 6 hours.
	// Unit: °C, °F.
	TempMin6h *float64 `json:"tempMin6h,omitempty"`
	// TempMax6h is the maximum 2 m temperature in the preceding 6 hours.
	// Unit: °C, °F.
	TempMax6h *float64 `json:"tempMax6h,omitempty"`
	// TempMin12h is the minimum 2 m temperature in the preceding 12 hours.
	// Unit: °C, °F.
	TempMin12h *float64 `json:"tempMin12h,omitempty"`
	// TempMax12h is the maximum 2 m temperature in the preceding 12 hours.
	// Unit: °C, °F.
	TempMax12h *float64 `json:"tempMax12h,omitempty"`
	// CloudCoverageLow is the low cloud coverage, in %.
	CloudCoverageLow *float64 `json:"cloudCoverageLow,omitempty"`
	// CloudCoverageMedium is the medium-height cloud coverage, in %.
	CloudCoverageMedium *float64 `json:"cloudCoverageMedium,omitempty"`
	// CloudCoverageHigh is the high cloud coverage, in %.
	CloudCoverageHigh *float64 `json:"cloudCoverageHigh,omitempty"`
	// GlobalRadiation is the global radiation over the preceding timespan.
	// Unit: Wh/m².
	GlobalRadiation *float64 `json:"globalRadiation"`
	// Prec12h is the precipitation over the previous 12 hours. Unit: mm,
	// inch.
	Prec12h *float64 `json:"prec12h,omitempty"`
	// Prec24h is the precipitation over the previous 24 hours. Unit: mm,
	// inch.
	Prec24h *float64 `json:"prec24h,omitempty"`
	// PrecTotal is the precipitation since the start of the model run.
	// Unit: mm, inch.
	PrecTotal *float64 `json:"precTotal,omitempty"`
	// SnowAmount6h is the snow of the last 6 hours as water equivalent.
	// Unit: mm, inch.
	SnowAmount6h *float64 `json:"snowAmount6h,omitempty"`
	// SnowAmount12h is the snow of the last 12 hours as water equivalent.
	// Unit: mm, inch.
	SnowAmount12h *float64 `json:"snowAmount12h,omitempty"`
	// SnowAmount24h is the snow of the last 24 hours as water equivalent.
	// Unit: mm, inch.
	SnowAmount24h *float64 `json:"snowAmount24h,omitempty"`
	// WmoCode is the present weather code of WMO code table 4677 (0–99),
	// e.g. 61 = slight continuous rain. See [ClassifyWmoCode].
	WmoCode *float64 `json:"wmoCode,omitempty"`
	// WeatherSymbol is a symbol for display, e.g. "partlycloudy" or
	// "rain_night". See [ToolsService.WeatherSymbol].
	WeatherSymbol *string `json:"weatherSymbol"`
}

// StandardForecast is the response of [ForecastService.Standard].
type StandardForecast struct {
	ForecastMeta
	// Resolution is the horizontal resolution of the model: "STANDARD"
	// (≥ ~10 km), "HIGH" (≥ ~4 km) or "SUPER_HIGH" (< ~4 km).
	Resolution string `json:"resolution"`
	// Data holds the time steps in chronological order.
	Data []StandardForecastEntry `json:"data"`
}

// AdvancedForecast is the response of [ForecastService.Advanced].
type AdvancedForecast struct {
	ForecastMeta
	// Resolution is the horizontal resolution of the model, see
	// [StandardForecast].
	Resolution string `json:"resolution"`
	// Data holds the time steps in chronological order.
	Data []AdvancedForecastEntry `json:"data"`
}

// WeatherRisk is a weather risk flagged for a day or part of a day.
type WeatherRisk struct {
	// Type is "wind" or "weather".
	Type string `json:"type"`
	// WeatherSymbol is the matching weather symbol.
	WeatherSymbol *string `json:"weatherSymbol"`
}

// PeriodSummary holds the values shared by a day and a part of a day in the
// 3-day forecast.
type PeriodSummary struct {
	// TempMax is the most probable maximum 2 m temperature. Unit: °C, °F.
	TempMax *float64 `json:"tempMax,omitempty"`
	// TempMin is the most probable minimum 2 m temperature. Unit: °C, °F.
	TempMin *float64 `json:"tempMin,omitempty"`
	// PrecCurrent is the expected precipitation in this period. Unit: mm,
	// inch.
	PrecCurrent *float64 `json:"precCurrent,omitempty"`
	// WindGust is the most probable wind gust speed. Unit: m/s, mph.
	WindGust *float64 `json:"windGust,omitempty"`
	// WindSpeed is the average wind speed. Unit: m/s, mph.
	WindSpeed *float64 `json:"windSpeed,omitempty"`
	// WindDirection is the average direction the wind blows from, in
	// degrees.
	WindDirection *float64 `json:"windDirection,omitempty"`
	// PrecProb is the probability of any precipitation, in %. Not
	// documented by the API; may be missing or change without notice.
	PrecProb *float64 `json:"precProb,omitempty"`
	// PrecProb1mm is the probability of at least 1 mm of precipitation, in
	// %. Not documented by the API.
	PrecProb1mm *float64 `json:"precProb1mm,omitempty"`
	// PrecProb10mm is the probability of at least 10 mm of precipitation,
	// in %. Not documented by the API.
	PrecProb10mm *float64 `json:"precProb10mm,omitempty"`
	// WeatherSymbol is a symbol for display.
	WeatherSymbol *string `json:"weatherSymbol"`
	// Risks are the weather risks during this period.
	Risks []WeatherRisk `json:"risks"`
}

// TimeOfDayForecast summarizes one part of a day.
type TimeOfDayForecast struct {
	PeriodSummary
	// TimeOfDay is "night" (0–6), "morning" (6–12), "afternoon" (12–18) or
	// "evening" (18–24).
	TimeOfDay string `json:"timeOfDay"`
	// IsDay reports whether most of this period is during daytime.
	IsDay bool `json:"isDay"`
}

// DailyForecast summarizes one day of the 3-day forecast.
type DailyForecast struct {
	PeriodSummary
	// DateTime is the local date (YYYY-MM-DD).
	DateTime string `json:"dateTime"`
	// DayName is "today", "tomorrow" or the weekday ("monday" … "sunday").
	DayName string `json:"dayName"`
	// SunHours is the most probable sunshine duration, in hours.
	SunHours *float64 `json:"sunHours,omitempty"`
	// CloudCoverage is the effective cloud coverage, in %.
	CloudCoverage *float64 `json:"cloudCoverage,omitempty"`
	// TimeOfDay holds night, morning, afternoon and evening, in this order.
	TimeOfDay []TimeOfDayForecast `json:"timeOfDay"`
}

// ThreeDayForecast is the response of [ForecastService.ThreeDay].
type ThreeDayForecast struct {
	ForecastMeta
	// Resolution is the horizontal resolution of the model, see
	// [StandardForecast].
	Resolution string `json:"resolution"`
	// Data holds three days. Early in the day the first entry is today;
	// later it starts with tomorrow.
	Data []DailyForecast `json:"data"`
}

// TrendDay is one day of the 14-day trend. The Low and High fields are the
// range across the models used.
type TrendDay struct {
	// DateTime is the local date (YYYY-MM-DD).
	DateTime string `json:"dateTime"`
	// IsWeekend reports whether the day is a Saturday or Sunday.
	IsWeekend bool `json:"isWeekend"`
	// Weekday is the abbreviated weekday: "Mon" … "Sun".
	Weekday string `json:"weekday"`
	// TempMax is the most probable maximum 2 m temperature. Unit: °C, °F.
	TempMax *float64 `json:"tempMax,omitempty"`
	// TempMaxLow is the lowest maximum temperature. Unit: °C, °F.
	TempMaxLow *float64 `json:"tempMaxLow,omitempty"`
	// TempMaxHigh is the highest maximum temperature. Unit: °C, °F.
	TempMaxHigh *float64 `json:"tempMaxHigh,omitempty"`
	// TempMin is the most probable minimum 2 m temperature. Unit: °C, °F.
	TempMin *float64 `json:"tempMin,omitempty"`
	// TempMinLow is the lowest minimum temperature. Unit: °C, °F.
	TempMinLow *float64 `json:"tempMinLow,omitempty"`
	// TempMinHigh is the highest minimum temperature. Unit: °C, °F.
	TempMinHigh *float64 `json:"tempMinHigh,omitempty"`
	// Prec is the most probable precipitation amount. Unit: mm, inch.
	Prec *float64 `json:"prec,omitempty"`
	// PrecLow is the lowest precipitation amount. Unit: mm, inch.
	PrecLow *float64 `json:"precLow,omitempty"`
	// PrecHigh is the highest precipitation amount. Unit: mm, inch.
	PrecHigh *float64 `json:"precHigh,omitempty"`
	// PrecProb1mm is the probability of at least 1 mm of precipitation, in
	// %.
	PrecProb1mm *float64 `json:"precProb1mm,omitempty"`
	// PrecProb10mm is the probability of at least 10 mm of precipitation,
	// in %.
	PrecProb10mm *float64 `json:"precProb10mm,omitempty"`
	// PrecType is "rain", "snow" or "snowrain" (sleet).
	PrecType *string `json:"precType,omitempty"`
	// PrecIntensity is 1 = normal precipitation, 2 = showers, 3 = heavy
	// showers.
	PrecIntensity *float64 `json:"precIntensity,omitempty"`
	// PrecWord is a text key describing precipitation.
	PrecWord *string `json:"precWord,omitempty"`
	// WindGust is the most probable wind gust speed. Unit: m/s, mph.
	WindGust *float64 `json:"windGust,omitempty"`
	// WindGustLow is the lowest gust speed. Unit: m/s, mph.
	WindGustLow *float64 `json:"windGustLow,omitempty"`
	// WindGustHigh is the highest gust speed. Unit: m/s, mph.
	WindGustHigh *float64 `json:"windGustHigh,omitempty"`
	// SunMaxPos is the astronomically possible sunshine duration, in hours.
	SunMaxPos *float64 `json:"sunMaxPos,omitempty"`
	// SunHours is the most probable sunshine duration, in hours.
	SunHours *float64 `json:"sunHours,omitempty"`
	// SunHoursRelative is the sunshine relative to the possible maximum,
	// in %.
	SunHoursRelative *float64 `json:"sunHoursRelative,omitempty"`
	// SunHoursLow is the lowest sunshine duration, in hours.
	SunHoursLow *float64 `json:"sunHoursLow,omitempty"`
	// SunHoursHigh is the highest sunshine duration, in hours.
	SunHoursHigh *float64 `json:"sunHoursHigh,omitempty"`
	// CloudCoverageEighths is the cloud coverage in eighths (okta): 4 =
	// 50 %.
	CloudCoverageEighths float64 `json:"cloudCoverageEighths"`
	// CloudWord is "clear", "few", "scattered", "broken" or "overcast".
	CloudWord string `json:"cloudWord"`
	// ThunderStorm is 1 = thunderstorms expected, 2 = heavy thunderstorms.
	ThunderStorm *float64 `json:"thunderStorm,omitempty"`
	// WeatherSymbol is a symbol for display.
	WeatherSymbol *string `json:"weatherSymbol"`
	// Risks are the weather risks on this day.
	Risks []WeatherRisk `json:"risks"`
}

// Trend14Days is the response of [ForecastService.Trend14Days].
type Trend14Days struct {
	ForecastMeta
	// NextRun is approximately when the next trend will be available.
	NextRun string `json:"nextRun"`
	// Data holds 14 days.
	Data []TrendDay `json:"data"`
}

// ThreeDayOptions are the options of [ForecastService.ThreeDay].
type ThreeDayOptions struct {
	// Units overrides the client's default units.
	Units Units
	// MinDays is the minimum number of days to return. Zero leaves it to
	// the API.
	MinDays int
	// Model requests a specific forecast model, e.g. "ICON-D2" or "ECMWF".
	// Empty lets the API choose the best model for the location.
	Model string
}

// ForecastService holds the forecast endpoints. Get it from
// [Client.Forecast].
type ForecastService struct{ c *Client }

// Standard returns a forecast with the standard parameter package.
func (s *ForecastService) Standard(ctx context.Context, loc Location, steps ForecastTimeSteps, opts *UnitOptions) (*StandardForecast, error) {
	var out StandardForecast
	units, err := s.series(ctx, loc, "standard", steps, opts, &out)
	if err != nil {
		return nil, err
	}
	if out.SystemOfUnits == "" {
		out.SystemOfUnits = units
	}
	return &out, nil
}

// StandardRaw is like [ForecastService.Standard] but returns the response
// body unchanged.
func (s *ForecastService) StandardRaw(ctx context.Context, loc Location, steps ForecastTimeSteps, opts *UnitOptions) (json.RawMessage, error) {
	r, _, err := s.seriesRequest(loc, "standard", steps, opts)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

// Advanced returns a forecast with the advanced parameter package, which
// adds temperature extremes, cloud layers, radiation, longer precipitation
// sums, the WMO code and a weather symbol.
func (s *ForecastService) Advanced(ctx context.Context, loc Location, steps ForecastTimeSteps, opts *UnitOptions) (*AdvancedForecast, error) {
	var out AdvancedForecast
	units, err := s.series(ctx, loc, "advanced", steps, opts, &out)
	if err != nil {
		return nil, err
	}
	if out.SystemOfUnits == "" {
		out.SystemOfUnits = units
	}
	return &out, nil
}

// AdvancedRaw is like [ForecastService.Advanced] but returns the response
// body unchanged.
func (s *ForecastService) AdvancedRaw(ctx context.Context, loc Location, steps ForecastTimeSteps, opts *UnitOptions) (json.RawMessage, error) {
	r, _, err := s.seriesRequest(loc, "advanced", steps, opts)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func (s *ForecastService) series(ctx context.Context, loc Location, kind string, steps ForecastTimeSteps, opts *UnitOptions, dst any) (Units, error) {
	r, units, err := s.seriesRequest(loc, kind, steps, opts)
	if err != nil {
		return "", err
	}
	return units, s.c.getObject(ctx, r, kind+" forecast", dst)
}

func (s *ForecastService) seriesRequest(loc Location, kind string, steps ForecastTimeSteps, opts *UnitOptions) (request, Units, error) {
	units, err := s.c.unitsFor(unitOption(opts))
	if err != nil {
		return request{}, "", err
	}
	path, err := loc.path()
	if err != nil {
		return request{}, "", err
	}
	if err := oneOf(steps, forecastTimeSteps, "timeSteps"); err != nil {
		return request{}, "", err
	}
	var q query
	q.add("units", string(units))
	return request{path: "/forecast" + path + "/" + kind + "/" + string(steps), query: q}, units, nil
}

// ThreeDay returns a summary of the next three days, each split into night,
// morning, afternoon and evening.
func (s *ForecastService) ThreeDay(ctx context.Context, loc Location, opts *ThreeDayOptions) (*ThreeDayForecast, error) {
	r, units, err := s.threeDayRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	var out ThreeDayForecast
	if err := s.c.getObject(ctx, r, "3-day forecast", &out); err != nil {
		return nil, err
	}
	if out.SystemOfUnits == "" {
		out.SystemOfUnits = units
	}
	return &out, nil
}

// ThreeDayRaw is like [ForecastService.ThreeDay] but returns the response
// body unchanged.
func (s *ForecastService) ThreeDayRaw(ctx context.Context, loc Location, opts *ThreeDayOptions) (json.RawMessage, error) {
	r, _, err := s.threeDayRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func (s *ForecastService) threeDayRequest(loc Location, opts *ThreeDayOptions) (request, Units, error) {
	var o ThreeDayOptions
	if opts != nil {
		o = *opts
	}
	units, err := s.c.unitsFor(o.Units)
	if err != nil {
		return request{}, "", err
	}
	path, err := loc.path()
	if err != nil {
		return request{}, "", err
	}
	if o.MinDays < 0 {
		return request{}, "", invalidArgument("MinDays must not be negative")
	}
	var q query
	q.add("units", string(units))
	q.addInt("minDays", o.MinDays)
	q.addString("model", o.Model)
	return request{
		path:   "/forecast" + path + "/3day",
		query:  q,
		accept: "application/vnd.kmw.v2+json",
	}, units, nil
}

// Trend14Days returns a 14-day trend with the range across several models.
func (s *ForecastService) Trend14Days(ctx context.Context, loc Location, opts *UnitOptions) (*Trend14Days, error) {
	r, units, err := s.trendRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	var out Trend14Days
	if err := s.c.getObject(ctx, r, "14-day trend", &out); err != nil {
		return nil, err
	}
	if out.SystemOfUnits == "" {
		out.SystemOfUnits = units
	}
	return &out, nil
}

// Trend14DaysRaw is like [ForecastService.Trend14Days] but returns the
// response body unchanged.
func (s *ForecastService) Trend14DaysRaw(ctx context.Context, loc Location, opts *UnitOptions) (json.RawMessage, error) {
	r, _, err := s.trendRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func (s *ForecastService) trendRequest(loc Location, opts *UnitOptions) (request, Units, error) {
	units, err := s.c.unitsFor(unitOption(opts))
	if err != nil {
		return request{}, "", err
	}
	path, err := loc.path()
	if err != nil {
		return request{}, "", err
	}
	var q query
	q.add("units", string(units))
	return request{path: "/forecast" + path + "/trend14days", query: q}, units, nil
}
