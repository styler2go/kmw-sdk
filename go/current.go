package kmw

// CurrentWeather is the response of [Client.Current].
type CurrentWeather struct {
	// Lat is the latitude used.
	Lat float64 `json:"lat"`
	// Lon is the longitude used.
	Lon float64 `json:"lon"`
	// Alt is the altitude of the location. Unit: m (metric), ft (imperial).
	Alt *float64 `json:"alt,omitempty"`
	// SystemOfUnits is the system of units of all values in the response.
	SystemOfUnits Units `json:"systemOfUnits"`
	// Data holds the current values keyed by parameter name, e.g. "temp",
	// "dewpoint", "pressureMsl", "humidityRelative", "windSpeed",
	// "windDirection", "windGust", "cloudCoverage", "sunHours",
	// "precCurrent", "snowAmount", "snowHeight", "isDay", "wmoCode" or
	// "weatherSymbol". Which parameters are present depends on the sources
	// available at the location. Units are those of the forecast parameter
	// with the same name (see [StandardForecastEntry] and
	// [AdvancedForecastEntry]); wind speeds are in m/s (metric) or mph
	// (imperial).
	Data map[string]CurrentValue `json:"data"`
}

// CurrentValue is one parameter of the current weather.
type CurrentValue struct {
	// DateTime is when the value was observed, analysed or forecast.
	DateTime string `json:"dateTime"`
	// Name is the parameter name, e.g. "temp".
	Name string `json:"name"`
	// Value is a float64, a string, a bool or nil. Its unit is the unit of
	// the forecast parameter with the same name. See [CurrentValue.Number].
	Value any `json:"value"`
	// Type is the data type reported by the API: "bool", "int", "float",
	// "string", "array" or "object".
	Type *string `json:"type,omitempty"`
	// Source is where the value comes from: "OBSERVATION" (a nearby
	// station, high precision), "ANALYSIS" (gridded analysis for Germany,
	// Austria, Switzerland and surroundings, medium precision), "FORECAST"
	// (a forecast model, worldwide) or "MIXED".
	Source *string `json:"source,omitempty"`
	// Station is the station that measured the value, for OBSERVATION
	// values.
	Station *StationInformation `json:"station,omitempty"`
}

// Number returns the value as a number. Numeric strings are converted.
func (v CurrentValue) Number() (float64, bool) {
	return toFloat(v.Value)
}

// Bool returns the value as a bool, e.g. for "isDay".
func (v CurrentValue) Bool() (value, ok bool) {
	value, ok = v.Value.(bool)
	return value, ok
}

// Text returns the value as a string, e.g. for "weatherSymbol".
func (v CurrentValue) Text() (string, bool) {
	s, ok := v.Value.(string)
	return s, ok
}
