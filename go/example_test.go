package kmw_test

import (
	"context"
	"errors"
	"fmt"
	"io"
	"log"
	"net/http"
	"net/http/httptest"
	"time"

	kmw "github.com/styler2go/kmw-sdk/go"
)

// fakeAPI starts a local server that answers every request with body and
// status. The examples use it so they run without network access or an API
// key.
func fakeAPI(status int, body string) *httptest.Server {
	return httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(status)
		io.WriteString(w, body)
	}))
}

// exampleClient returns a client that talks to server. Real code leaves out
// WithBaseURL and passes its own key, or sets KACHELMANN_API_KEY.
func exampleClient(server *httptest.Server) *kmw.Client {
	client, err := kmw.NewClient(
		kmw.WithAPIKey("test-key-not-real"),
		kmw.WithBaseURL(server.URL),
	)
	if err != nil {
		log.Fatal(err)
	}
	return client
}

func ExampleNewClient() {
	// Without WithAPIKey the key is read from the KACHELMANN_API_KEY
	// environment variable. Never hard-code a real key.
	client, err := kmw.NewClient(
		kmw.WithUnits(kmw.Imperial),
		kmw.WithTimeout(5*time.Second),
		kmw.WithRetries(2),
	)
	if err != nil {
		log.Fatal(err)
	}
	_ = client
}

func ExampleForecastService_Standard() {
	server := fakeAPI(200, `{
		"lat": 52.52, "lon": 13.4, "timeZone": "Europe/Berlin", "systemOfUnits": "metric",
		"run": "2030-01-01T00:00:00+00:00", "resolution": "STANDARD",
		"data": {
			"0": {"dateTime": "2030-01-01T03:00:00+00:00", "isDay": false, "temp": 1.5, "windSpeed": 4.2},
			"1": {"dateTime": "2030-01-01T06:00:00+00:00", "isDay": false, "temp": 0.8, "windSpeed": 3.6}
		}
	}`)
	defer server.Close()
	client := exampleClient(server)

	forecast, err := client.Forecast.Standard(context.Background(), kmw.Location{Lat: 52.52, Lon: 13.4}, kmw.Forecast3h, nil)
	if err != nil {
		log.Fatal(err)
	}
	for _, step := range forecast.Data {
		// Wind speed is m/s in metric responses.
		wind := kmw.Round(kmw.MpsToKmh(*step.WindSpeed), 1)
		fmt.Printf("%s %.1f °C, wind %.1f km/h\n", step.DateTime, step.Temp, wind)
	}
	// Output:
	// 2030-01-01T03:00:00+00:00 1.5 °C, wind 15.1 km/h
	// 2030-01-01T06:00:00+00:00 0.8 °C, wind 13.0 km/h
}

func ExampleClient_Current() {
	server := fakeAPI(200, `{
		"lat": 52.52, "lon": 13.4, "systemOfUnits": "metric",
		"data": {"temp": {"dateTime": "2030-01-01T12:00:00+00:00", "name": "temp", "value": 3.4, "source": "OBSERVATION"}}
	}`)
	defer server.Close()
	client := exampleClient(server)

	current, err := client.Current(context.Background(), kmw.Location{Lat: 52.52, Lon: 13.4}, nil)
	if err != nil {
		log.Fatal(err)
	}
	if temp, ok := current.Data["temp"].Number(); ok {
		fmt.Printf("%.1f °C (%s)\n", temp, *current.Data["temp"].Source)
	}
	// Output: 3.4 °C (OBSERVATION)
}

func ExampleStationsService_Search() {
	server := fakeAPI(200, `[
		{"id": "900001", "name": "Example Station", "lat": "12.51", "lon": "-30.2", "alt": 4,
		 "precision": "high", "type": "WMO", "distance": 1.2}
	]`)
	defer server.Close()
	client := exampleClient(server)

	stations, err := client.Stations.Search(context.Background(), kmw.Location{Lat: 12.5, Lon: -30.25}, &kmw.StationSearchOptions{Radius: 10})
	if err != nil {
		log.Fatal(err)
	}
	for _, s := range stations {
		// Numeric strings in the response are converted to numbers.
		fmt.Printf("%s %s at %.2f/%.2f, %.1f km away\n", s.ID, s.Name, s.Lat, s.Lon, *s.Distance)
	}
	// Output: 900001 Example Station at 12.51/-30.20, 1.2 km away
}

func ExampleToolsService_WeatherSymbolURL() {
	client, err := kmw.NewClient(kmw.WithAPIKey("test-key-not-real"))
	if err != nil {
		log.Fatal(err)
	}
	url, err := client.Tools.WeatherSymbolURL("partlycloudy_night")
	if err != nil {
		log.Fatal(err)
	}
	fmt.Println(url)
	// Output: https://api.kachelmannwetter.com/v02/tools/weatherSymbol/partlycloudy_night.svg
}

func ExamplePermissionDeniedError() {
	server := fakeAPI(403, `{"title": "AccessDenied", "detail": "Location not allowed"}`)
	defer server.Close()
	client := exampleClient(server)

	_, err := client.Tools.Astronomy(context.Background(), kmw.Location{Lat: 52.52, Lon: 13.4})

	var denied *kmw.PermissionDeniedError
	if errors.As(err, &denied) {
		fmt.Println(denied.StatusCode, denied.Problem.Title)
	}
	var apiErr *kmw.APIError
	if errors.As(err, &apiErr) {
		fmt.Println("every HTTP error is also an *APIError")
	}
	// Output:
	// 403 AccessDenied
	// every HTTP error is also an *APIError
}

func ExampleWithRetry() {
	client, err := kmw.NewClient(
		kmw.WithAPIKey("test-key-not-real"),
		kmw.WithRetry(kmw.RetryConfig{Retries: 3, MinDelay: time.Second, MaxDelay: 30 * time.Second}),
	)
	if err != nil {
		log.Fatal(err)
	}
	_ = client
}

func ExampleClassifyWmoCode() {
	for _, code := range []float64{0, 61, 95, 120} {
		category, ok := kmw.ClassifyWmoCode(code)
		fmt.Println(code, category, ok)
	}
	// Output:
	// 0 none true
	// 61 rain true
	// 95 thunderstorm true
	// 120  false
}

func ExampleRound() {
	fmt.Println(kmw.Round(kmw.KnotsToKmh(12), 1))
	fmt.Println(kmw.Round(kmw.CelsiusToFahrenheit(21.5), 0))
	// Output:
	// 22.2
	// 71
}
