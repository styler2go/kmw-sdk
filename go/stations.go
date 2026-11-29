package kmw

import (
	"context"
	"encoding/json"
	"sort"
)

// ObservationTimeSteps is the resolution of station observations. It also
// determines how much history the API returns.
type ObservationTimeSteps string

const (
	// Observations10min are raw observations of the last 6 hours.
	Observations10min ObservationTimeSteps = "10min"
	// Observations1h are hourly aggregates of the last 24 hours.
	Observations1h ObservationTimeSteps = "1h"
	// Observations1d are daily aggregates (local midnight to midnight) of
	// the last 7 days.
	Observations1d ObservationTimeSteps = "1d"
)

var (
	observationTimeSteps = []ObservationTimeSteps{Observations10min, Observations1h, Observations1d}
	aggregateTimeSteps   = []ObservationTimeSteps{Observations1h, Observations1d}
)

// StationInformation describes a weather station.
type StationInformation struct {
	// ID is the station ID, used by [StationsService.Latest] and
	// [StationsService.Observations].
	ID string `json:"id"`
	// Name is the station name.
	Name string `json:"name"`
	// Lat is the latitude of the station, in decimal degrees.
	Lat float64 `json:"lat"`
	// Lon is the longitude of the station, in decimal degrees.
	Lon float64 `json:"lon"`
	// Alt is the altitude of the station. Unit: m.
	Alt float64 `json:"alt"`
	// Precision says how precise the measurements are, e.g. "high". Some
	// amateur stations are less precise.
	Precision string `json:"precision"`
	// Type is the station network, e.g. "WMO" or "VH" (Vereinigte Hagel).
	Type string `json:"type"`
	// RecentlyActive reports whether the station sent measurements
	// recently.
	RecentlyActive *bool `json:"recentlyActive,omitempty"`
	// Distance is the distance to the requested location. Unit: km. Only
	// set by [StationsService.Search].
	Distance *float64 `json:"distance,omitempty"`
}

// Location returns the position of the station.
func (s StationInformation) Location() Location {
	return Location{Lat: s.Lat, Lon: s.Lon}
}

// StationHeader holds the station fields shared by all observation
// responses.
type StationHeader struct {
	// StationID is the station ID.
	StationID string `json:"stationId"`
	// Name is the station name.
	Name string `json:"name"`
	// Lat is the latitude in decimal degrees.
	Lat *float64 `json:"lat"`
	// Lon is the longitude in decimal degrees.
	Lon *float64 `json:"lon"`
	// Ele is the elevation of the station. Unit: m.
	Ele *float64 `json:"ele"`
}

// LatestObservationValue is one measured value of [StationsService.Latest].
// Units as in [StationObservation].
type LatestObservationValue struct {
	// DateTime is when the value was measured.
	DateTime string `json:"dateTime"`
	// Name is the parameter name, e.g. "temp" or "windGust".
	Name string `json:"name"`
	// Value is a float64, a string (as sent by the API) or nil. See
	// [LatestObservationValue.Number].
	Value any `json:"value"`
}

// Number returns the value as a number. Numeric strings are converted.
func (v LatestObservationValue) Number() (float64, bool) {
	return toFloat(v.Value)
}

// StationLatest is the response of [StationsService.Latest].
type StationLatest struct {
	StationHeader
	// Data holds the latest value of each measured parameter, keyed by
	// parameter name. Always metric, wind speeds in knots, see
	// [StationObservation].
	Data map[string]LatestObservationValue `json:"data"`
}

// Threshold is the result of a threshold analysis requested with
// [ObservationOptions.Threshold].
type Threshold struct {
	// Name is the analyzed parameter, e.g. "temp".
	Name string `json:"name"`
	// CountAbove is the number of values above ThresholdValue.
	CountAbove int `json:"countAbove"`
	// Count is the number of all measured values.
	Count int `json:"count"`
	// ThresholdValue is the threshold that was used.
	ThresholdValue float64 `json:"thresholdValue"`
}

// StationObservation is one raw (10-minute) observation. Station values are
// always metric, regardless of the client's units; wind speeds are in knots
// (see [KnotsToKmh]).
type StationObservation struct {
	// DateTime is the time of the observation.
	DateTime string `json:"dateTime"`
	// Temp is the temperature 2 m above ground. Unit: °C.
	Temp *float64 `json:"temp,omitempty"`
	// Dewpoint is the dew point. Unit: °C.
	Dewpoint *float64 `json:"dewpoint,omitempty"`
	// WetBulbTemp is the wet-bulb temperature. Unit: °C.
	WetBulbTemp *float64 `json:"wetBulbTemp,omitempty"`
	// WindSpeed is the average 10-minute wind speed. Unit: kn.
	WindSpeed *float64 `json:"windSpeed,omitempty"`
	// WindDirection is the direction the wind blows from, in degrees.
	WindDirection *float64 `json:"windDirection,omitempty"`
	// WindGust is the wind gust speed since the last observation. Unit: kn.
	WindGust *float64 `json:"windGust,omitempty"`
	// WindGust10m is the wind gust speed within 10 minutes. Unit: kn.
	WindGust10m *float64 `json:"windGust10m,omitempty"`
	// WindGust1h is the wind gust speed within 1 hour. Unit: kn.
	WindGust1h *float64 `json:"windGust1h,omitempty"`
	// HumidityRelative is the relative humidity. Unit: %.
	HumidityRelative *float64 `json:"humidityRelative,omitempty"`
	// PressureMsl is the pressure at mean sea level (QFF). Unit: hPa.
	PressureMsl *float64 `json:"pressureMsl,omitempty"`
	// Pressure is the pressure at station level (QFE). Unit: hPa.
	Pressure *float64 `json:"pressure,omitempty"`
	// PressureChange is the pressure change within 3 hours. Unit: hPa.
	PressureChange *float64 `json:"pressureChange,omitempty"`
	// Temp5cm is the temperature 5 cm above ground. Unit: °C.
	Temp5cm *float64 `json:"temp5cm,omitempty"`
	// Temp5cmMin is the minimum temperature 5 cm above ground. Unit: °C.
	Temp5cmMin *float64 `json:"temp5cmMin,omitempty"`
	// TempMin is the minimum 2 m temperature of the last 12 hours. Unit: °C.
	TempMin *float64 `json:"tempMin,omitempty"`
	// TempMax is the maximum 2 m temperature of the last 12 hours. Unit: °C.
	TempMax *float64 `json:"tempMax,omitempty"`
	// TempMin1h is the minimum 2 m temperature of the last hour. Unit: °C.
	TempMin1h *float64 `json:"tempMin1h,omitempty"`
	// TempMax1h is the maximum 2 m temperature of the last hour. Unit: °C.
	TempMax1h *float64 `json:"tempMax1h,omitempty"`
	// Prec is the precipitation during PrecHours. Unit: mm.
	Prec *float64 `json:"prec,omitempty"`
	// PrecHours is the reference period of Prec. Unit: h.
	PrecHours *float64 `json:"precHours,omitempty"`
	// Prec10m is the precipitation within 10 minutes. Unit: mm.
	Prec10m *float64 `json:"prec10m,omitempty"`
	// Prec1h is the precipitation within 1 hour. Unit: mm.
	Prec1h *float64 `json:"prec1h,omitempty"`
	// Prec6h is the precipitation within 6 hours. Unit: mm.
	Prec6h *float64 `json:"prec6h,omitempty"`
	// Prec24h is the precipitation within 24 hours. Unit: mm.
	Prec24h *float64 `json:"prec24h,omitempty"`
	// SnowHeight is the current snow depth. Unit: cm.
	SnowHeight *float64 `json:"snowHeight,omitempty"`
	// GlobalRadiation10m is the global radiation within 10 minutes. Unit:
	// kJ/m².
	GlobalRadiation10m *float64 `json:"globalRadiation10m,omitempty"`
	// GlobalRadiation1h is the global radiation within 1 hour. Unit: kJ/m².
	GlobalRadiation1h *float64 `json:"globalRadiation1h,omitempty"`
	// GlobalRadiation24h is the global radiation within 24 hours. Unit:
	// J/cm² (1 J/cm² = 10 kJ/m²).
	GlobalRadiation24h *float64 `json:"globalRadiation24h,omitempty"`
	// LeafWet is the leaf wetness. Unit: %.
	LeafWet *float64 `json:"leafWet,omitempty"`
	// SoilTemp10 is the soil temperature 10 cm below the surface. Unit: °C.
	SoilTemp10 *float64 `json:"soilTemp10,omitempty"`
	// SoilTemp20 is the soil temperature 20 cm below the surface. Unit: °C.
	SoilTemp20 *float64 `json:"soilTemp20,omitempty"`
	// SoilTemp80 is the soil temperature 80 cm below the surface. Unit: °C.
	SoilTemp80 *float64 `json:"soilTemp80,omitempty"`
	// SoilTemp120 is the soil temperature 120 cm below the surface. Unit:
	// °C.
	SoilTemp120 *float64 `json:"soilTemp120,omitempty"`
	// SoilHumidity10 is the soil humidity 10 cm below the surface. Unit: %.
	SoilHumidity10 *float64 `json:"soilHumidity10,omitempty"`
	// SoilHumidity20 is the soil humidity 20 cm below the surface. Unit: %.
	SoilHumidity20 *float64 `json:"soilHumidity20,omitempty"`
	// SoilHumidity30 is the soil humidity 30 cm below the surface. Unit: %.
	SoilHumidity30 *float64 `json:"soilHumidity30,omitempty"`
	// SoilHumidity60 is the soil humidity 60 cm below the surface. Unit: %.
	SoilHumidity60 *float64 `json:"soilHumidity60,omitempty"`
	// SoilHumidity80 is the soil humidity 80 cm below the surface. Unit: %.
	SoilHumidity80 *float64 `json:"soilHumidity80,omitempty"`
	// SoilHumidity120 is the soil humidity 120 cm below the surface. Unit:
	// %.
	SoilHumidity120 *float64 `json:"soilHumidity120,omitempty"`
	// SoilWaterPot10 is the soil water potential 10 cm below the surface.
	// Unit: kPa.
	SoilWaterPot10 *float64 `json:"soilWaterPot10,omitempty"`
	// SoilWaterPot30 is the soil water potential 30 cm below the surface.
	// Unit: kPa.
	SoilWaterPot30 *float64 `json:"soilWaterPot30,omitempty"`
	// SoilWaterPot60 is the soil water potential 60 cm below the surface.
	// Unit: kPa.
	SoilWaterPot60 *float64 `json:"soilWaterPot60,omitempty"`
	// Thresholds holds the threshold analyses requested with
	// [ObservationOptions.Threshold], keyed by parameter name.
	Thresholds map[string]Threshold `json:"thresholds"`
}

// StationObservationAggregate is one hourly or daily aggregate of station
// observations. Always metric; wind speeds in knots.
type StationObservationAggregate struct {
	// DateTime is the start of the aggregated interval.
	DateTime string `json:"dateTime"`
	// Temp is the latest temperature in the interval. Unit: °C.
	Temp *float64 `json:"temp,omitempty"`
	// TempMean is the mean temperature. Unit: °C.
	TempMean *float64 `json:"tempMean,omitempty"`
	// TempMin is the minimum temperature. Unit: °C.
	TempMin *float64 `json:"tempMin,omitempty"`
	// TempMax is the maximum temperature. Unit: °C.
	TempMax *float64 `json:"tempMax,omitempty"`
	// DewpointMean is the mean dew point. Unit: °C.
	DewpointMean *float64 `json:"dewpointMean,omitempty"`
	// PrecSum is the precipitation sum. Unit: mm.
	PrecSum *float64 `json:"precSum,omitempty"`
	// PrecSumBest is the best precipitation value, possibly corrected with
	// radar data. Unit: mm.
	PrecSumBest *float64 `json:"precSumBest,omitempty"`
	// PrecSumModified reports whether PrecSumBest was corrected with radar
	// data.
	PrecSumModified *bool `json:"precSumModified,omitempty"`
	// Prec24h is the precipitation sum of the previous 24 hours. Unit: mm.
	Prec24h *float64 `json:"prec24h,omitempty"`
	// SnowHeightMean is the mean snow depth. Unit: cm.
	SnowHeightMean *float64 `json:"snowHeightMean,omitempty"`
	// SnowHeightMin is the minimum snow depth. Unit: cm.
	SnowHeightMin *float64 `json:"snowHeightMin,omitempty"`
	// SnowHeightMax is the maximum snow depth. Unit: cm.
	SnowHeightMax *float64 `json:"snowHeightMax,omitempty"`
	// WetBulbTempMean is the mean wet-bulb temperature. Unit: °C.
	WetBulbTempMean *float64 `json:"wetBulbTempMean,omitempty"`
	// WetBulbTempMin is the minimum wet-bulb temperature. Unit: °C.
	WetBulbTempMin *float64 `json:"wetBulbTempMin,omitempty"`
	// WetBulbTempMax is the maximum wet-bulb temperature. Unit: °C.
	WetBulbTempMax *float64 `json:"wetBulbTempMax,omitempty"`
	// Temp5cmMin is the minimum temperature 5 cm above ground. Unit: °C.
	Temp5cmMin *float64 `json:"temp5cmMin,omitempty"`
	// WindSpeedMean is the mean wind speed. Unit: kn.
	WindSpeedMean *float64 `json:"windSpeedMean,omitempty"`
	// WindSpeedMax is the maximum wind speed. Unit: kn.
	WindSpeedMax *float64 `json:"windSpeedMax,omitempty"`
	// WindGustMax is the maximum wind gust. Unit: kn.
	WindGustMax *float64 `json:"windGustMax,omitempty"`
	// WindDirectionMean is the mean wind direction, in degrees.
	WindDirectionMean *float64 `json:"windDirectionMean,omitempty"`
	// PressureMean is the mean pressure at station level (QFE). Unit: hPa.
	PressureMean *float64 `json:"pressureMean,omitempty"`
	// PressureMslMean is the mean pressure at mean sea level (QFF). Unit:
	// hPa.
	PressureMslMean *float64 `json:"pressureMslMean,omitempty"`
	// HumidityRelativeMean is the mean relative humidity. Unit: %.
	HumidityRelativeMean *float64 `json:"humidityRelativeMean,omitempty"`
	// GlobalRadiationSum is the sum of global radiation. Unit: kJ/m².
	GlobalRadiationSum *float64 `json:"globalRadiationSum,omitempty"`
	// LeafWetMean is the mean leaf wetness. Unit: %.
	LeafWetMean *float64 `json:"leafWetMean,omitempty"`
	// SoilTemp10Mean is the mean soil temperature 10 cm deep. Unit: °C.
	SoilTemp10Mean *float64 `json:"soilTemp10Mean,omitempty"`
	// SoilTemp20Mean is the mean soil temperature 20 cm deep. Unit: °C.
	SoilTemp20Mean *float64 `json:"soilTemp20Mean,omitempty"`
	// SoilTemp80Mean is the mean soil temperature 80 cm deep. Unit: °C.
	SoilTemp80Mean *float64 `json:"soilTemp80Mean,omitempty"`
	// SoilTemp120Mean is the mean soil temperature 120 cm deep. Unit: °C.
	SoilTemp120Mean *float64 `json:"soilTemp120Mean,omitempty"`
	// SoilHumidity10Mean is the mean soil humidity 10 cm deep. Unit: %.
	SoilHumidity10Mean *float64 `json:"soilHumidity10Mean,omitempty"`
	// SoilHumidity20Mean is the mean soil humidity 20 cm deep. Unit: %.
	SoilHumidity20Mean *float64 `json:"soilHumidity20Mean,omitempty"`
	// SoilHumidity30Mean is the mean soil humidity 30 cm deep. Unit: %.
	SoilHumidity30Mean *float64 `json:"soilHumidity30Mean,omitempty"`
	// SoilHumidity60Mean is the mean soil humidity 60 cm deep. Unit: %.
	SoilHumidity60Mean *float64 `json:"soilHumidity60Mean,omitempty"`
	// SoilHumidity80Mean is the mean soil humidity 80 cm deep. Unit: %.
	SoilHumidity80Mean *float64 `json:"soilHumidity80Mean,omitempty"`
	// SoilHumidity120Mean is the mean soil humidity 120 cm deep. Unit: %.
	SoilHumidity120Mean *float64 `json:"soilHumidity120Mean,omitempty"`
	// SoilWaterPot10Mean is the mean soil water potential 10 cm deep. Unit:
	// kPa.
	SoilWaterPot10Mean *float64 `json:"soilWaterPot10Mean,omitempty"`
	// SoilWaterPot30Mean is the mean soil water potential 30 cm deep. Unit:
	// kPa.
	SoilWaterPot30Mean *float64 `json:"soilWaterPot30Mean,omitempty"`
	// SoilWaterPot60Mean is the mean soil water potential 60 cm deep. Unit:
	// kPa.
	SoilWaterPot60Mean *float64 `json:"soilWaterPot60Mean,omitempty"`
	// Thresholds holds the threshold analyses requested with
	// [ObservationOptions.Threshold], keyed by parameter name.
	Thresholds map[string]Threshold `json:"thresholds"`
	// QualityFlagsRaw holds the raw quality flags of the aggregated data.
	QualityFlagsRaw *string `json:"qualityFlagsRaw,omitempty"`
}

// StationObservations is the response of [StationsService.Observations].
type StationObservations struct {
	StationHeader
	// Data holds the observations in chronological order.
	Data []StationObservation `json:"data"`
}

// StationObservationAggregates is the response of
// [StationsService.Aggregates].
type StationObservationAggregates struct {
	StationHeader
	// Data holds the aggregates in chronological order.
	Data []StationObservationAggregate `json:"data"`
}

// StationSearchMaxRadius is the largest search radius (km) the API accepted
// in tests. Larger radii are answered with a [PermissionDeniedError]. The spec
// does not state this limit and it may depend on the plan, so the SDK does not
// enforce it; compare against it to avoid the 403.
const StationSearchMaxRadius = 25

// StationSearchOptions are the options of [StationsService.Search].
type StationSearchOptions struct {
	// Radius is the search radius. Unit: km. Zero uses the API default.
	// Radii above [StationSearchMaxRadius] (25 km) are rejected with a
	// [PermissionDeniedError] on common plans.
	Radius float64
}

// ObservationOptions are the options of the observation calls.
type ObservationOptions struct {
	// Threshold requests a threshold analysis per parameter, e.g.
	// {"temp": 0.1} counts the values above 0.1 °C. Results are in the
	// Thresholds field of each entry.
	Threshold map[string]float64
}

// StationsService holds the weather station endpoints. Get it from
// [Client.Stations]. Station values are always metric with wind speeds in
// knots.
type StationsService struct{ c *Client }

// Search returns the stations near a location, nearest first.
func (s *StationsService) Search(ctx context.Context, loc Location, opts *StationSearchOptions) ([]StationInformation, error) {
	r, err := s.searchRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	var out []StationInformation
	if err := s.c.getCollection(ctx, r, "station search", &out); err != nil {
		return nil, err
	}
	return out, nil
}

// SearchRaw is like [StationsService.Search] but returns the response body
// unchanged.
func (s *StationsService) SearchRaw(ctx context.Context, loc Location, opts *StationSearchOptions) (json.RawMessage, error) {
	r, err := s.searchRequest(loc, opts)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func (s *StationsService) searchRequest(loc Location, opts *StationSearchOptions) (request, error) {
	path, err := loc.path()
	if err != nil {
		return request{}, err
	}
	var q query
	if opts != nil {
		if opts.Radius < 0 {
			return request{}, invalidArgument("Radius must not be negative")
		}
		q.addNumber("radius", opts.Radius)
	}
	return request{path: "/station/search" + path, query: q}, nil
}

// Latest returns the latest value of each parameter a station measures.
func (s *StationsService) Latest(ctx context.Context, stationID string) (*StationLatest, error) {
	r, err := latestRequest(stationID)
	if err != nil {
		return nil, err
	}
	var out StationLatest
	if err := s.c.getObject(ctx, r, "latest observations", &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// LatestRaw is like [StationsService.Latest] but returns the response body
// unchanged.
func (s *StationsService) LatestRaw(ctx context.Context, stationID string) (json.RawMessage, error) {
	r, err := latestRequest(stationID)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func latestRequest(stationID string) (request, error) {
	seg, err := segment(stationID, "stationID")
	if err != nil {
		return request{}, err
	}
	return request{path: "/station/" + seg + "/observations/latest"}, nil
}

// Observations returns the raw 10-minute observations of the last 6 hours.
// For hourly or daily aggregates use [StationsService.Aggregates].
func (s *StationsService) Observations(ctx context.Context, stationID string, opts *ObservationOptions) (*StationObservations, error) {
	r, err := observationsRequest(stationID, Observations10min, observationTimeSteps, opts)
	if err != nil {
		return nil, err
	}
	var out StationObservations
	if err := s.c.getObject(ctx, r, "observations", &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// Aggregates returns hourly ([Observations1h], last 24 hours) or daily
// ([Observations1d], last 7 days) aggregates of station observations.
func (s *StationsService) Aggregates(ctx context.Context, stationID string, steps ObservationTimeSteps, opts *ObservationOptions) (*StationObservationAggregates, error) {
	r, err := observationsRequest(stationID, steps, aggregateTimeSteps, opts)
	if err != nil {
		return nil, err
	}
	var out StationObservationAggregates
	if err := s.c.getObject(ctx, r, "observations", &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// ObservationsRaw returns the observations of any resolution with the
// response body unchanged.
func (s *StationsService) ObservationsRaw(ctx context.Context, stationID string, steps ObservationTimeSteps, opts *ObservationOptions) (json.RawMessage, error) {
	r, err := observationsRequest(stationID, steps, observationTimeSteps, opts)
	if err != nil {
		return nil, err
	}
	return s.c.getRaw(ctx, r)
}

func observationsRequest(stationID string, steps ObservationTimeSteps, allowed []ObservationTimeSteps, opts *ObservationOptions) (request, error) {
	seg, err := segment(stationID, "stationID")
	if err != nil {
		return request{}, err
	}
	if err := oneOf(steps, allowed, "timeSteps"); err != nil {
		return request{}, err
	}
	var q query
	if opts != nil {
		names := make([]string, 0, len(opts.Threshold))
		for name := range opts.Threshold {
			names = append(names, name)
		}
		sort.Strings(names)
		for _, name := range names {
			q.add("threshold["+name+"]", jsNumber(opts.Threshold[name]))
		}
	}
	return request{path: "/station/" + seg + "/observations/" + string(steps), query: q}, nil
}
