package kmw

import (
	"context"
	"encoding/json"
)

// LocationClient has every location-based endpoint for one fixed location.
// Its methods mirror the client's methods without the location argument and
// send the same requests. Create it with [Client.Location].
type LocationClient struct {
	// Forecast holds the forecast endpoints for the location.
	Forecast *LocationForecast
	// Stations holds the station search for the location.
	Stations *LocationStations
	// Tools holds the astronomy endpoint for the location.
	Tools *LocationTools

	client *Client
	loc    Location
}

// LocationForecast is [ForecastService] with the location already set.
type LocationForecast struct {
	s   *ForecastService
	loc Location
}

// LocationStations is the station search of [StationsService] with the
// location already set.
type LocationStations struct {
	s   *StationsService
	loc Location
}

// LocationTools is the astronomy endpoint of [ToolsService] with the
// location already set.
type LocationTools struct {
	s   *ToolsService
	loc Location
}

// Location returns the location-based endpoints for loc, so the location is
// passed once instead of on every call. It validates loc immediately and
// returns an error wrapping [ErrInvalidArgument] if it is out of range.
//
//	berlin, err := client.Location(kmw.Location{Lat: 52.52, Lon: 13.41})
//	current, err := berlin.Current(ctx, nil)
//	days, err := berlin.Forecast.ThreeDay(ctx, nil)
func (c *Client) Location(loc Location) (*LocationClient, error) {
	if _, err := loc.path(); err != nil {
		return nil, err
	}
	return &LocationClient{
		Forecast: &LocationForecast{s: c.Forecast, loc: loc},
		Stations: &LocationStations{s: c.Stations, loc: loc},
		Tools:    &LocationTools{s: c.Tools, loc: loc},
		client:   c,
		loc:      loc,
	}, nil
}

// Coordinates returns the location.
func (l *LocationClient) Coordinates() Location { return l.loc }

// Current is [Client.Current] for the location.
func (l *LocationClient) Current(ctx context.Context, opts *UnitOptions) (*CurrentWeather, error) {
	return l.client.Current(ctx, l.loc, opts)
}

// CurrentRaw is [Client.CurrentRaw] for the location.
func (l *LocationClient) CurrentRaw(ctx context.Context, opts *UnitOptions) (json.RawMessage, error) {
	return l.client.CurrentRaw(ctx, l.loc, opts)
}

// Standard is [ForecastService.Standard] for the location.
func (f *LocationForecast) Standard(ctx context.Context, steps ForecastTimeSteps, opts *UnitOptions) (*StandardForecast, error) {
	return f.s.Standard(ctx, f.loc, steps, opts)
}

// StandardRaw is [ForecastService.StandardRaw] for the location.
func (f *LocationForecast) StandardRaw(ctx context.Context, steps ForecastTimeSteps, opts *UnitOptions) (json.RawMessage, error) {
	return f.s.StandardRaw(ctx, f.loc, steps, opts)
}

// Advanced is [ForecastService.Advanced] for the location.
func (f *LocationForecast) Advanced(ctx context.Context, steps ForecastTimeSteps, opts *UnitOptions) (*AdvancedForecast, error) {
	return f.s.Advanced(ctx, f.loc, steps, opts)
}

// AdvancedRaw is [ForecastService.AdvancedRaw] for the location.
func (f *LocationForecast) AdvancedRaw(ctx context.Context, steps ForecastTimeSteps, opts *UnitOptions) (json.RawMessage, error) {
	return f.s.AdvancedRaw(ctx, f.loc, steps, opts)
}

// ThreeDay is [ForecastService.ThreeDay] for the location.
func (f *LocationForecast) ThreeDay(ctx context.Context, opts *ThreeDayOptions) (*ThreeDayForecast, error) {
	return f.s.ThreeDay(ctx, f.loc, opts)
}

// ThreeDayRaw is [ForecastService.ThreeDayRaw] for the location.
func (f *LocationForecast) ThreeDayRaw(ctx context.Context, opts *ThreeDayOptions) (json.RawMessage, error) {
	return f.s.ThreeDayRaw(ctx, f.loc, opts)
}

// Trend14Days is [ForecastService.Trend14Days] for the location.
func (f *LocationForecast) Trend14Days(ctx context.Context, opts *UnitOptions) (*Trend14Days, error) {
	return f.s.Trend14Days(ctx, f.loc, opts)
}

// Trend14DaysRaw is [ForecastService.Trend14DaysRaw] for the location.
func (f *LocationForecast) Trend14DaysRaw(ctx context.Context, opts *UnitOptions) (json.RawMessage, error) {
	return f.s.Trend14DaysRaw(ctx, f.loc, opts)
}

// Search is [StationsService.Search] for the location.
func (s *LocationStations) Search(ctx context.Context, opts *StationSearchOptions) ([]StationInformation, error) {
	return s.s.Search(ctx, s.loc, opts)
}

// SearchRaw is [StationsService.SearchRaw] for the location.
func (s *LocationStations) SearchRaw(ctx context.Context, opts *StationSearchOptions) (json.RawMessage, error) {
	return s.s.SearchRaw(ctx, s.loc, opts)
}

// Astronomy is [ToolsService.Astronomy] for the location.
func (t *LocationTools) Astronomy(ctx context.Context) (*Astronomy, error) {
	return t.s.Astronomy(ctx, t.loc)
}

// AstronomyRaw is [ToolsService.AstronomyRaw] for the location.
func (t *LocationTools) AstronomyRaw(ctx context.Context) (json.RawMessage, error) {
	return t.s.AstronomyRaw(ctx, t.loc)
}
