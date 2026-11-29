package kmw

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"reflect"
	"testing"
)

func TestLocationClientSendsTheSameRequests(t *testing.T) {
	var urls []string
	record := roundTripFunc(func(r *http.Request) (*http.Response, error) {
		urls = append(urls, r.URL.String())
		return respond(200, astronomyBody), nil
	})
	c := newTestClient(t, WithTransport(record))
	place, err := c.Location(testLocation)
	if err != nil {
		t.Fatal(err)
	}
	if place.Coordinates() != testLocation {
		t.Errorf("Coordinates() = %+v", place.Coordinates())
	}
	ctx := context.Background()
	units := &UnitOptions{Units: Imperial}
	radius := &StationSearchOptions{Radius: 10}
	three := &ThreeDayOptions{MinDays: 2}

	pairs := map[string][2]func() (json.RawMessage, error){
		"current":     {func() (json.RawMessage, error) { return c.CurrentRaw(ctx, testLocation, units) }, func() (json.RawMessage, error) { return place.CurrentRaw(ctx, units) }},
		"standard":    {func() (json.RawMessage, error) { return c.Forecast.StandardRaw(ctx, testLocation, Forecast3h, units) }, func() (json.RawMessage, error) { return place.Forecast.StandardRaw(ctx, Forecast3h, units) }},
		"advanced":    {func() (json.RawMessage, error) { return c.Forecast.AdvancedRaw(ctx, testLocation, Forecast1h, nil) }, func() (json.RawMessage, error) { return place.Forecast.AdvancedRaw(ctx, Forecast1h, nil) }},
		"threeDay":    {func() (json.RawMessage, error) { return c.Forecast.ThreeDayRaw(ctx, testLocation, three) }, func() (json.RawMessage, error) { return place.Forecast.ThreeDayRaw(ctx, three) }},
		"trend14Days": {func() (json.RawMessage, error) { return c.Forecast.Trend14DaysRaw(ctx, testLocation, nil) }, func() (json.RawMessage, error) { return place.Forecast.Trend14DaysRaw(ctx, nil) }},
		"search":      {func() (json.RawMessage, error) { return c.Stations.SearchRaw(ctx, testLocation, radius) }, func() (json.RawMessage, error) { return place.Stations.SearchRaw(ctx, radius) }},
		"astronomy":   {func() (json.RawMessage, error) { return c.Tools.AstronomyRaw(ctx, testLocation) }, func() (json.RawMessage, error) { return place.Tools.AstronomyRaw(ctx) }},
	}
	for name, pair := range pairs {
		urls = nil
		for _, call := range pair {
			if _, err := call(); err != nil {
				t.Fatalf("%s: %v", name, err)
			}
		}
		if len(urls) != 2 || urls[0] != urls[1] {
			t.Errorf("%s: requests differ: %v", name, urls)
		}
	}

	direct, err := c.Tools.Astronomy(ctx, testLocation)
	if err != nil {
		t.Fatal(err)
	}
	bound, err := place.Tools.Astronomy(ctx)
	if err != nil {
		t.Fatal(err)
	}
	if !reflect.DeepEqual(direct, bound) {
		t.Errorf("Astronomy differs: %+v vs %+v", direct, bound)
	}
}

func TestLocationClientValidatesImmediately(t *testing.T) {
	c := newTestClient(t, WithTransport(roundTripFunc(func(r *http.Request) (*http.Response, error) {
		t.Errorf("unexpected request to %s", r.URL)
		return nil, errors.New("no request expected")
	})))
	_, err := c.Location(Location{Lat: 91, Lon: 0})
	if !errors.Is(err, ErrInvalidArgument) {
		t.Fatalf("got %v, want ErrInvalidArgument", err)
	}
}
