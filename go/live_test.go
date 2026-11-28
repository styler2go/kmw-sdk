package kmw_test

// Live tests against the real API. They are opt-in only:
//
//	KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=... go test -run Live -v ./...
//
// Without both variables every test is skipped. A run makes about 15
// read-only requests; mind your plan's daily limit. The key is only read
// from the environment and never logged.

import (
	"context"
	"errors"
	"os"
	"strings"
	"testing"
	"time"

	kmw "github.com/styler2go/kmw-sdk/go"
)

// livePlace is a public place (Berlin, Alexanderplatz), not anyone's home.
var livePlace = kmw.Location{Lat: 52.5219, Lon: 13.4132}

func liveClient(t *testing.T) (*kmw.Client, context.Context) {
	t.Helper()
	if os.Getenv("KACHELMANN_LIVE_TEST") != "1" || strings.TrimSpace(os.Getenv(kmw.APIKeyEnv)) == "" {
		t.Skip("live tests need KACHELMANN_LIVE_TEST=1 and KACHELMANN_API_KEY")
	}
	client, err := kmw.NewClient(kmw.WithRetries(1))
	if err != nil {
		t.Fatal(err)
	}
	ctx, cancel := context.WithTimeout(context.Background(), time.Minute)
	t.Cleanup(cancel)
	return client, ctx
}

func TestLiveCurrent(t *testing.T) {
	client, ctx := liveClient(t)
	current, err := client.Current(ctx, livePlace, nil)
	if err != nil {
		t.Fatal(err)
	}
	if current.SystemOfUnits != kmw.Metric || len(current.Data) == 0 {
		t.Errorf("unexpected current weather: units %q, %d values", current.SystemOfUnits, len(current.Data))
	}
	if rl := client.RateLimit(); rl == nil || rl.Limit == nil || *rl.Limit <= 0 {
		t.Errorf("no rate-limit headers: %+v", rl)
	}
}

func TestLiveForecasts(t *testing.T) {
	client, ctx := liveClient(t)
	standard, err := client.Forecast.Standard(ctx, livePlace, kmw.Forecast3h, nil)
	if err != nil {
		t.Fatal(err)
	}
	if len(standard.Data) == 0 {
		t.Error("standard forecast is empty")
	}
	advanced, err := client.Forecast.Advanced(ctx, livePlace, kmw.Forecast1h, &kmw.UnitOptions{Units: kmw.Imperial})
	if err != nil {
		t.Fatal(err)
	}
	if advanced.SystemOfUnits != kmw.Imperial || len(advanced.Data) == 0 {
		t.Errorf("advanced forecast: units %q, %d steps", advanced.SystemOfUnits, len(advanced.Data))
	}
	threeDay, err := client.Forecast.ThreeDay(ctx, livePlace, nil)
	if err != nil {
		t.Fatal(err)
	}
	if len(threeDay.Data) == 0 || len(threeDay.Data[0].TimeOfDay) == 0 {
		t.Error("three-day forecast is empty")
	}
	trend, err := client.Forecast.Trend14Days(ctx, livePlace, nil)
	if err != nil {
		t.Fatal(err)
	}
	if len(trend.Data) == 0 {
		t.Error("14-day trend is empty")
	}
}

func TestLiveStations(t *testing.T) {
	client, ctx := liveClient(t)
	stations, err := client.Stations.Search(ctx, livePlace, &kmw.StationSearchOptions{Radius: 25})
	if err != nil {
		t.Fatal(err)
	}
	if len(stations) == 0 {
		t.Fatal("no stations found")
	}
	id := stations[0].ID
	latest, err := client.Stations.Latest(ctx, id)
	if err != nil {
		t.Fatal(err)
	}
	if latest.Data == nil {
		t.Error("latest observations are nil")
	}
	_, err = client.Stations.Aggregates(ctx, id, kmw.Observations1h, &kmw.ObservationOptions{Threshold: map[string]float64{"temp": 0}})
	var denied *kmw.PermissionDeniedError
	if err != nil && !errors.As(err, &denied) {
		// Plans without station history answer 403; anything else is a
		// failure.
		t.Fatal(err)
	}
}

func TestLiveTools(t *testing.T) {
	client, ctx := liveClient(t)
	astronomy, err := client.Tools.Astronomy(ctx, livePlace)
	if err != nil {
		t.Fatal(err)
	}
	if len(astronomy.DailyData) == 0 {
		t.Error("astronomy has no days")
	}
	svg, err := client.Tools.WeatherSymbol(ctx, "partlycloudy")
	if err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(svg, "<svg") {
		t.Error("weather symbol is not an SVG")
	}
}

// TestLiveWeatherSymbolWithoutKey documents that the symbol endpoint needs no
// key, which WeatherSymbolURL relies on.
func TestLiveWeatherSymbolWithoutKey(t *testing.T) {
	_, ctx := liveClient(t)
	t.Setenv(kmw.APIKeyEnv, "")
	anonymous, err := kmw.NewClient()
	if err != nil {
		t.Fatal(err)
	}
	svg, err := anonymous.Tools.WeatherSymbol(ctx, "sunshine")
	if err != nil {
		t.Fatalf("weatherSymbol without key: %v", err)
	}
	if !strings.Contains(svg, "<svg") {
		t.Error("weather symbol is not an SVG")
	}
}

func TestLiveClimate(t *testing.T) {
	client, ctx := liveClient(t)
	results, err := client.Experimental.Climate.Search(ctx, "Berlin")
	var authErr *kmw.AuthenticationError
	var denied *kmw.PermissionDeniedError
	switch {
	case err == nil:
		t.Logf("climate with customer key: accepted (%d results)", len(results))
	case errors.As(err, &authErr) || errors.As(err, &denied):
		t.Logf("climate with customer key: rejected (%v)", err)
	default:
		t.Fatal(err)
	}
}

func TestLivePhotos(t *testing.T) {
	client, ctx := liveClient(t)
	if _, err := client.Photos.Counts(ctx); err != nil {
		t.Fatal(err)
	}
}
