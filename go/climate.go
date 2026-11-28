package kmw

import (
	"bytes"
	"context"
	"encoding/json"
	"regexp"
	"strconv"
	"strings"
)

// This file holds the experimental climate endpoints. They power the climate
// pages of kachelmannwetter.com and are not part of the documented v02 API.
// Field names follow the API, including its snake_case keys.

const climateBase = "/_frontend"

// maxComparedYears is the number of compared years the website allows.
const maxComparedYears = 5

var countryPattern = regexp.MustCompile(`^[A-Za-z]{2}$`)

// ClimateParameter is a climate parameter.
type ClimateParameter string

const (
	// ClimateMeanTemperature is the mean air temperature. Unit: °C.
	ClimateMeanTemperature ClimateParameter = "tlmean"
	// ClimatePrecipitation is the precipitation sum. Unit: mm.
	ClimatePrecipitation ClimateParameter = "rrsum"
	// ClimateSunshine is the sunshine duration. Unit: h.
	ClimateSunshine ClimateParameter = "shsum"
)

var climateParameters = []ClimateParameter{ClimateMeanTemperature, ClimatePrecipitation, ClimateSunshine}

// ClimateYearSpan is a span of years with data.
type ClimateYearSpan struct {
	// X is the first year.
	X int `json:"x"`
	// X2 is the last year (inclusive).
	X2 int `json:"x2"`
}

// ClimateAvailability holds the years with data per parameter ("tlmean",
// "rrsum", "shsum").
type ClimateAvailability map[string][]ClimateYearSpan

// ClimateMapStation is a station of [ClimateService.Stations].
type ClimateMapStation struct {
	// Member is the data source, e.g. "dwd_daily".
	Member string `json:"member"`
	// Country is the ISO 3166-1 alpha-2 country code.
	Country string `json:"country"`
	// Station is the climate station ID for the other climate methods,
	// e.g. "dwd-00000".
	Station string `json:"station"`
	// Title is the display name.
	Title string `json:"title"`
	// Lat is the latitude in decimal degrees.
	Lat float64 `json:"lat"`
	// Lon is the longitude in decimal degrees.
	Lon float64 `json:"lon"`
	// Start is the first day with data, e.g. "1891-01-01 00:00:00+00".
	Start string `json:"start"`
	// Max is the highest temperature on record. Unit: °C.
	Max *float64 `json:"max"`
	// MaxTime is the date of Max.
	MaxTime *string `json:"max_time"`
	// Years is the number of years with data.
	Years int `json:"years"`
	// Availability is the share of available data, 0–1.
	Availability float64 `json:"availability"`
	// Quality is the data quality, 0–1.
	Quality float64 `json:"quality"`
	// Details holds the years with data per parameter.
	Details ClimateAvailability `json:"details"`
}

// Location returns the position of the station.
func (s ClimateMapStation) Location() Location { return Location{Lat: s.Lat, Lon: s.Lon} }

// ClimateCity is a large city, shown on the climate map for orientation.
type ClimateCity struct {
	Name string  `json:"name"`
	Lat  float64 `json:"lat"`
	// Lng is the longitude (named "lng" by the API).
	Lng        float64 `json:"lng"`
	Country    string  `json:"country"`
	Population int     `json:"population"`
}

// ClimateStationList is the response of [ClimateService.Stations].
type ClimateStationList struct {
	Stations []ClimateMapStation `json:"stations"`
	Cities   []ClimateCity       `json:"cities"`
}

// ClimateSearchResult is one hit of [ClimateService.Search].
type ClimateSearchResult struct {
	// Name is the climate station ID for the other climate methods, e.g.
	// "dwd-00000".
	Name string `json:"name"`
	// Title is the display name.
	Title string `json:"title"`
	// StationID is the internal numeric station ID.
	StationID int `json:"station_id"`
	// Member is the data source, e.g. "dwd_daily".
	Member string `json:"member"`
	// Country is the ISO 3166-1 alpha-2 country code.
	Country string `json:"country"`
	// Start is the first year with data.
	Start int `json:"start"`
	// End is the last year with data.
	End         int `json:"end"`
	Years       int `json:"years"`
	ActualYears int `json:"actual_years"`
	// TlmeanAvail is the number of years with temperature data.
	TlmeanAvail *int `json:"tlmean_avail,omitempty"`
	// RrsumAvail is the number of years with precipitation data.
	RrsumAvail *int `json:"rrsum_avail,omitempty"`
	// Distance is the distance to the matched place. Unit: m. 0 for a
	// direct match.
	Distance float64 `json:"distance"`
	// Feature is "m" if the station itself matched and "r" for a station
	// near a matching place.
	Feature string `json:"feature"`
	// Source is "direct_match" or the name of the matching place.
	Source     string `json:"source"`
	SourceType int    `json:"source_type"`
	NumberMax  *int   `json:"number_max,omitempty"`
	MatchType  int    `json:"match_type"`
}

// ClimateFilter is a filter of a climate chart, as used by the website's
// controls.
type ClimateFilter struct {
	// Param is the query parameter the filter sets, a string such as
	// "seasons" or a list such as ["start", "end"].
	Param any `json:"param"`
	// Type is the control type, e.g. "year-span", "select", "toggle",
	// "year" or "year-multiselect".
	Type   string              `json:"type"`
	Name   string              `json:"name"`
	Config ClimateFilterConfig `json:"config"`
}

// ClimateFilterConfig configures a [ClimateFilter].
type ClimateFilterConfig struct {
	From    *int `json:"from,omitempty"`
	To      *int `json:"to,omitempty"`
	Default any  `json:"default,omitempty"`
	// Limit is the maximum number of selected values.
	Limit  *int     `json:"limit,omitempty"`
	Values []string `json:"values,omitempty"`
}

// ClimateCapabilityParameter is a parameter of a [ClimateCapability].
type ClimateCapabilityParameter struct {
	// ClimatePeriods are the reference periods available for this
	// parameter.
	ClimatePeriods []string `json:"climatePeriods"`
	// Type is the parameter.
	Type ClimateParameter `json:"type"`
	// Name is the localized display name.
	Name string `json:"name"`
	// Aggregation is "sum" for totals (precipitation, sunshine) and "none"
	// for means.
	Aggregation string `json:"aggregation"`
}

// ClimateFilterGroup holds the filters of one grouping.
type ClimateFilterGroup struct {
	// GroupType is the grouping, e.g. "byYear", "bySeason", "byMonth" or
	// "daily".
	GroupType string          `json:"groupType"`
	Filters   []ClimateFilter `json:"filters"`
}

// ClimateCapability is a chart type a climate station supports.
type ClimateCapability struct {
	// Name is the localized display name.
	Name string `json:"name"`
	// Type is "stripes", "heatmap" or "spaghetti".
	Type       string                       `json:"type"`
	Parameters []ClimateCapabilityParameter `json:"parameters"`
	Filters    []ClimateFilterGroup         `json:"filters"`
}

// ClimateRecord is a record value of a climate station.
type ClimateRecord struct {
	// Unit is the unit of Temp, e.g. "°C" or "mm".
	Unit string `json:"unit"`
	// Temp is the record value (named "temp" for every record type).
	Temp float64 `json:"temp"`
	// Date is when the record happened.
	Date string `json:"date"`
	// Format is a display format hint, e.g. for monthly records.
	Format *string `json:"format,omitempty"`
}

// ClimateStationDetails describes a climate station.
type ClimateStationDetails struct {
	// Name is the climate station ID, e.g. "dwd-00000".
	Name  string `json:"name"`
	Title string `json:"title"`
	// Country is the country name.
	Country string `json:"country"`
	Start   string `json:"start"`
	End     string `json:"end"`
	// References are the available reference periods, e.g. "1961-1990".
	References []string `json:"references"`
	Region     *string  `json:"region"`
	Source     string   `json:"source"`
	ID         string   `json:"id"`
}

// ClimateStationInfo is the station part of [ClimateStation].
type ClimateStationInfo struct {
	Details      ClimateStationDetails `json:"details"`
	Capabilities []ClimateCapability   `json:"capabilities"`
	Observations ClimateAvailability   `json:"observations"`
	StationID    string                `json:"stationId"`
}

// ClimateStation is the response of [ClimateService.Station].
type ClimateStation struct {
	Station ClimateStationInfo `json:"station"`
	// Records holds the records of the station, keyed by type, e.g.
	// "max_temp", "min_temp", "rain_day" or "rain_avg_month".
	Records map[string]ClimateRecord `json:"records"`
}

// ClimateCell is a row of a climate matrix, sent by the API as the array
// [year, index, value]. The meaning of Index depends on the matrix: an
// index into [ClimateStripes].Categories, a month (1–12), a season (0 =
// spring, 1 = summer, 2 = autumn, 3 = winter) or 1 for yearly values.
type ClimateCell struct {
	Year  int
	Index int
	// Value is nil if there is no data. Unit: see [ClimateParameter].
	Value *float64
}

// MarshalJSON encodes the cell as [year, index, value].
func (c ClimateCell) MarshalJSON() ([]byte, error) {
	return json.Marshal([]any{c.Year, c.Index, c.Value})
}

// UnmarshalJSON decodes [year, index, value].
func (c *ClimateCell) UnmarshalJSON(data []byte) error {
	values, err := tupleValues(data, 3)
	if err != nil {
		return err
	}
	*c = ClimateCell{Year: tupleInt(values[0]), Index: tupleInt(values[1]), Value: tupleFloat(values[2])}
	return nil
}

// ClimatePoint is a point of a daily series, sent by the API as the array
// [dayOfYear, value].
type ClimatePoint struct {
	// Day is the day of the year, 1–366.
	Day int
	// Value is nil if there is no data. Unit: see [ClimateParameter].
	Value *float64
}

// MarshalJSON encodes the point as [dayOfYear, value].
func (p ClimatePoint) MarshalJSON() ([]byte, error) {
	return json.Marshal([]any{p.Day, p.Value})
}

// UnmarshalJSON decodes [dayOfYear, value].
func (p *ClimatePoint) UnmarshalJSON(data []byte) error {
	values, err := tupleValues(data, 2)
	if err != nil {
		return err
	}
	*p = ClimatePoint{Day: tupleInt(values[0]), Value: tupleFloat(values[1])}
	return nil
}

// tupleValues decodes a JSON array leniently: missing items are nil, and
// anything that is not an array gives n nil items.
func tupleValues(data []byte, n int) ([]any, error) {
	values := make([]any, n)
	if bytes.Equal(bytes.TrimSpace(data), []byte("null")) {
		return values, nil
	}
	dec := json.NewDecoder(bytes.NewReader(data))
	dec.UseNumber()
	var v any
	if err := dec.Decode(&v); err != nil {
		return nil, err
	}
	items, _ := v.([]any)
	copy(values, items)
	return values, nil
}

func tupleFloat(v any) *float64 {
	if f, ok := toFloat(v); ok {
		return &f
	}
	return nil
}

func tupleInt(v any) int {
	f, _ := toFloat(v)
	return int(f)
}

// ClimateStripes is the response of [ClimateService.Stripes] ("warming
// stripes"). The Index of each matrix cell points into Categories.
type ClimateStripes struct {
	Categories []string      `json:"categories"`
	Matrix     []ClimateCell `json:"matrix"`
	// Request holds the request parameters as echoed by the API.
	Request map[string]any `json:"request"`
}

// ClimateHeatmapMatrix holds the cells of a heatmap.
type ClimateHeatmapMatrix struct {
	// Monthly cells have the month (1–12) as Index.
	Monthly []ClimateCell `json:"monthly"`
	// Seasonal cells have the season (0 = spring, 1 = summer, 2 = autumn,
	// 3 = winter) as Index.
	Seasonal []ClimateCell `json:"seasonal"`
	// Yearly cells have 1 as Index.
	Yearly []ClimateCell `json:"yearly"`
}

// ClimateHeatmap is the response of [ClimateService.Heatmap].
type ClimateHeatmap struct {
	// Type is "absolute" or "difference".
	Type   string               `json:"type"`
	Param  ClimateParameter     `json:"param"`
	Matrix ClimateHeatmapMatrix `json:"matrix"`
	// Request holds the request parameters as echoed by the API.
	Request map[string]any `json:"request"`
}

// ClimateDailySeries is the daily series of one year.
type ClimateDailySeries struct {
	// Name is the year.
	Name int `json:"name"`
	// Selected reports whether the year was requested in ComparedYears.
	Selected bool           `json:"selected"`
	Data     []ClimatePoint `json:"data"`
}

// ClimateReferenceSeries is the daily series of the reference period.
type ClimateReferenceSeries struct {
	// Name is the reference period, e.g. "1961-1990".
	Name string         `json:"name"`
	Data []ClimatePoint `json:"data"`
}

// ClimateSpaghetti is the response of [ClimateService.Spaghetti]: one line
// per year plus the reference period.
type ClimateSpaghetti struct {
	Series    []ClimateDailySeries   `json:"series"`
	Reference ClimateReferenceSeries `json:"reference"`
	// Request holds the request parameters as echoed by the API.
	Request map[string]any `json:"request"`
}

// ClimateChartOptions are the options shared by the climate charts.
type ClimateChartOptions struct {
	// Param is the parameter (required).
	Param ClimateParameter
	// Start is the first year. Zero means all years.
	Start int
	// End is the last year. Zero means up to the latest year.
	End int
	// Reference is the reference period, e.g. "1961-1990" (see
	// [ClimateStationDetails].References).
	Reference string
	// Type is "absolute" for absolute values or "difference" for the
	// difference to the reference period.
	Type string
}

// ClimateStripesOptions are the options of [ClimateService.Stripes].
type ClimateStripesOptions struct {
	ClimateChartOptions
	// By is "byYear" (default, one stripe per year) or "bySeason" (one
	// stripe per year for one season).
	By string
	// Season is "spring", "summer", "autumn" or "winter", for By
	// "bySeason".
	Season string
}

// ClimateHeatmapOptions are the options of [ClimateService.Heatmap].
type ClimateHeatmapOptions struct {
	ClimateChartOptions
	// By is "byYear" (default, all years) or "byMonth" (the months of
	// Year).
	By string
	// Year is the year for By "byMonth".
	Year int
}

// ClimateSpaghettiOptions are the options of [ClimateService.Spaghetti].
type ClimateSpaghettiOptions struct {
	ClimateChartOptions
	// ComparedYears are the years to highlight (Selected), at most 5.
	ComparedYears []int
}

// ClimateService holds the experimental climate time series endpoints
// (warming stripes, heatmaps, daily curves) of long-term stations. Get it
// from [Client.Experimental].
//
// These endpoints are not part of the documented v02 API: they power the
// climate pages of kachelmannwetter.com and may change or disappear at any
// time. They are called with your API key. In a live test (November 2026) a
// regular customer key was rejected with a [PermissionDeniedError] (403).
type ClimateService struct{ c *Client }

// Stations returns the climate stations of a country (ISO 3166-1 alpha-2
// code such as "DE"), plus large cities for orientation.
func (s *ClimateService) Stations(ctx context.Context, country string) (*ClimateStationList, error) {
	if !countryPattern.MatchString(country) {
		return nil, invalidArgument(`country must be an ISO 3166-1 alpha-2 code, e.g. "DE"`)
	}
	var q query
	q.add("country", strings.ToUpper(country))
	var out ClimateStationList
	if err := s.c.getObject(ctx, request{path: climateBase + "/v2/climate/map", query: q}, "climate stations", &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// Search finds climate stations by station or place name.
func (s *ClimateService) Search(ctx context.Context, text string) ([]ClimateSearchResult, error) {
	text = strings.TrimSpace(text)
	if text == "" {
		return nil, invalidArgument("query must not be empty")
	}
	var q query
	q.add("query", text)
	var out []ClimateSearchResult
	if err := s.c.getCollection(ctx, request{path: climateBase + "/climate/search", query: q}, "climate search", &out); err != nil {
		return nil, err
	}
	return out, nil
}

// Station returns station details, supported charts, data availability and
// records.
func (s *ClimateService) Station(ctx context.Context, stationID string) (*ClimateStation, error) {
	seg, err := segment(stationID, "stationId")
	if err != nil {
		return nil, err
	}
	var out ClimateStation
	if err := s.c.getObject(ctx, request{path: climateBase + "/climate/" + seg}, "climate station", &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// Stripes returns warming stripes: one value per year, or per season of
// each year.
func (s *ClimateService) Stripes(ctx context.Context, stationID string, opts ClimateStripesOptions) (*ClimateStripes, error) {
	by := opts.By
	if by == "" {
		by = "byYear"
	}
	if err := oneOf(by, []string{"byYear", "bySeason"}, "by"); err != nil {
		return nil, err
	}
	var extra query
	extra.addString("seasons", opts.Season)
	var out ClimateStripes
	if err := s.chart(ctx, stationID, "stripes/"+by, opts.ClimateChartOptions, extra, &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// Heatmap returns a heatmap of monthly, seasonal and yearly values.
func (s *ClimateService) Heatmap(ctx context.Context, stationID string, opts ClimateHeatmapOptions) (*ClimateHeatmap, error) {
	by := opts.By
	if by == "" {
		by = "byYear"
	}
	if err := oneOf(by, []string{"byYear", "byMonth"}, "by"); err != nil {
		return nil, err
	}
	var extra query
	extra.addInt("year", opts.Year)
	var out ClimateHeatmap
	if err := s.chart(ctx, stationID, "heatmap/"+by, opts.ClimateChartOptions, extra, &out); err != nil {
		return nil, err
	}
	return &out, nil
}

// Spaghetti returns the daily values of each year ("spaghetti" chart) plus
// the reference period.
func (s *ClimateService) Spaghetti(ctx context.Context, stationID string, opts ClimateSpaghettiOptions) (*ClimateSpaghetti, error) {
	if len(opts.ComparedYears) > maxComparedYears {
		return nil, invalidArgument("comparedYears accepts at most %d years", maxComparedYears)
	}
	var extra query
	for i, year := range opts.ComparedYears {
		extra.add("comparedYear["+strconv.Itoa(i)+"]", strconv.Itoa(year))
	}
	var out ClimateSpaghetti
	if err := s.chart(ctx, stationID, "spaghetti/daily", opts.ClimateChartOptions, extra, &out); err != nil {
		return nil, err
	}
	return &out, nil
}

func (s *ClimateService) chart(ctx context.Context, stationID, chart string, opts ClimateChartOptions, extra query, dst any) error {
	seg, err := segment(stationID, "stationId")
	if err != nil {
		return err
	}
	if err := oneOf(opts.Param, climateParameters, "param"); err != nil {
		return err
	}
	var q query
	q.add("param", string(opts.Param))
	q.addInt("start", opts.Start)
	q.addInt("end", opts.End)
	q.addString("reference", opts.Reference)
	q.addString("type", opts.Type)
	q = append(q, extra...)
	return s.c.getObject(ctx, request{path: climateBase + "/climate/" + seg + "/" + chart, query: q}, "climate "+chart, dst)
}
