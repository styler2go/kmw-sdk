# kmw – Go client for the Kachelmannwetter API

[![Go Reference](https://pkg.go.dev/badge/github.com/styler2go/kmw-sdk/go.svg)](https://pkg.go.dev/github.com/styler2go/kmw-sdk/go)

**Documentation:** [styler2go.github.io/kmw-sdk](https://styler2go.github.io/kmw-sdk/) – guides with examples in every language, and the API reference.

Typed Go client for the
[Kachelmannwetter / Meteologix weather API](https://api.kachelmannwetter.com/v02/_doc.json) (v02).

- Covers every documented endpoint: current weather, forecasts, station observations, astronomy and weather symbols.
- The doc comment of every value names its unit.
- Normalized responses: collections are always slices or maps (the API mixes the two), and numeric strings become numbers. Every documented endpoint also has a `...Raw` variant that returns the unmodified body.
- Typed errors that work with `errors.As`. `context.Context` on every call, per-attempt timeouts, optional retries and goroutine-safe rate-limit info.
- Standard library only. Go 1.25 or newer. A `*kmw.Client` is safe for concurrent use.

> This is an unofficial client. It is not affiliated with Kachelmann GmbH or Meteologix AG.
> Using the API requires your own subscription and API key; their
> [terms of service](https://accounts.meteologix.com/static/api-nutzungsbedingungen) apply.

## Install

```sh
go get github.com/styler2go/kmw-sdk/go
```

```go
import kmw "github.com/styler2go/kmw-sdk/go"
```

## Quickstart

```go
package main

import (
	"context"
	"fmt"
	"log"

	kmw "github.com/styler2go/kmw-sdk/go"
)

func main() {
	// Reads KACHELMANN_API_KEY from the environment if WithAPIKey is omitted.
	client, err := kmw.NewClient()
	if err != nil {
		log.Fatal(err)
	}
	ctx := context.Background()
	berlin := kmw.Location{Lat: 52.52, Lon: 13.41}

	current, err := client.Current(ctx, berlin, nil)
	if err != nil {
		log.Fatal(err)
	}
	if temp, ok := current.Data["temp"].Number(); ok {
		fmt.Printf("now: %.1f °C\n", temp)
	}

	forecast, err := client.Forecast.ThreeDay(ctx, berlin, nil)
	if err != nil {
		log.Fatal(err)
	}
	for _, day := range forecast.Data {
		if day.TempMin != nil && day.TempMax != nil {
			fmt.Printf("%s: %.0f–%.0f °C\n", day.DateTime, *day.TempMin, *day.TempMax)
		}
	}
}
```

Get an API key in the [Meteologix account portal](https://accounts.meteologix.com/subscriptions)
under "Manage API Keys". The Hobby plan allows two locations, 120 requests per minute and 700 per day.

Optional values are pointers (`*float64`, `*string`): `nil` means the API did not send the value.

### Client options

```go
client, err := kmw.NewClient(
	kmw.WithAPIKey(key),                // default: $KACHELMANN_API_KEY
	kmw.WithUnits(kmw.Imperial),        // default: kmw.Metric
	kmw.WithTimeout(5*time.Second),     // per attempt, default 10 s, 0 disables
	kmw.WithRetries(2),                 // default: 0 (off)
	kmw.WithHeaders(map[string]string{"User-Agent": "my-app/1.0"}),
	kmw.WithHTTPClient(httpClient),     // or kmw.WithTransport(roundTripper)
)
```

Invalid options make `NewClient` return an error that matches `kmw.ErrInvalidArgument`.
`WithHeaders` cannot set `X-API-Key` or `Authorization`; those headers are dropped.

### Plans and API locations

Depending on the subscription, a key works worldwide or only for the **API locations** set in the account portal
(Hobby / Smart-Home plans: at most two). Set them under "Manage API locations" in the
[subscription list](https://accounts.meteologix.com/subscriptions) before the first request.
The API has no endpoint to read these locations, so the client cannot check a location before sending a request.
A request outside your locations, or for a station your plan does not cover, fails with a `*kmw.PermissionDeniedError` (HTTP 403).
`Problem` holds the API's explanation; `Error()` contains it too, followed by a hint to check the API locations
(`kmw.PermissionDeniedHint`):

```go
_, err := client.Forecast.ThreeDay(ctx, kmw.Location{Lat: 48.14, Lon: 11.58}, nil)
var denied *kmw.PermissionDeniedError
if errors.As(err, &denied) {
	fmt.Println("not covered by this key:", err)
}
```

### Enterprise authentication (Basic / Bearer)

The API also documents HTTP Basic and Bearer authentication, but only
"for internal and enterprise use". **Use it only if Meteologix told you to**; everyone else uses an API key.

```go
client, err := kmw.NewClient(kmw.WithEnterpriseAuth(kmw.BearerAuth{Token: token}))
// or: kmw.WithEnterpriseAuth(kmw.BasicAuth{Username: user, Password: password})
```

With enterprise auth the client sends an `Authorization` header instead of `X-API-Key`. Don't pass `WithAPIKey` as well
(`NewClient` returns an error); `KACHELMANN_API_KEY` is ignored. This SDK's tests check the headers only, not a live enterprise account.

## Endpoints

| Method | Endpoint | Returns |
| --- | --- | --- |
| `client.Current(ctx, loc, opts)` | `GET /current/{lat}/{lon}` | Current values, keyed by parameter (`Data["temp"]`) |
| `client.Forecast.Standard(ctx, loc, steps, opts)` | `GET /forecast/…/standard/{steps}` | Standard parameter package. `steps`: `kmw.Forecast1h`, `Forecast3h`, `Forecast6h` |
| `client.Forecast.Advanced(ctx, loc, steps, opts)` | `GET /forecast/…/advanced/{steps}` | Standard parameters plus min/max, cloud layers, radiation, snow, WMO code, symbol |
| `client.Forecast.ThreeDay(ctx, loc, opts)` | `GET /forecast/…/3day` | Day and time-of-day summaries with risks (`opts`: `Units`, `MinDays`, `Model`) |
| `client.Forecast.Trend14Days(ctx, loc, opts)` | `GET /forecast/…/trend14days` | 14-day trend with ranges and probabilities |
| `client.Stations.Search(ctx, loc, opts)` | `GET /station/search/{lat}/{lon}` | Nearby stations (`Radius` and `Distance` in km, `Radius` at most 25) |
| `client.Stations.Latest(ctx, id)` | `GET /station/{id}/observations/latest` | Latest values, keyed by parameter |
| `client.Stations.Observations(ctx, id, opts)` | `GET /station/{id}/observations/10min` | Raw 10-minute observations (6 h) |
| `client.Stations.Aggregates(ctx, id, steps, opts)` | `GET /station/{id}/observations/{1h,1d}` | Hourly (24 h) or daily (7 d) aggregates. `steps`: `kmw.Observations1h`, `Observations1d` |
| `client.Tools.Astronomy(ctx, loc)` | `GET /tools/astronomy/{lat}/{lon}` | Sun and moon times for 14 days |
| `client.Tools.WeatherSymbol(ctx, symbol)` | `GET /tools/weatherSymbol/{symbol}.svg` | SVG markup |
| `client.Tools.WeatherSymbolURL(symbol)` | – | Symbol URL for `<img src>` (no request) |

`opts` may be `nil`. Station observations accept thresholds, sent as `threshold[name]=value`:

```go
obs, err := client.Stations.Aggregates(ctx, "10637", kmw.Observations1h,
	&kmw.ObservationOptions{Threshold: map[string]float64{"temp": 0}})
// obs.Data[i].Thresholds["temp"].CountAbove
```

A `kmw.Location` holds `Lat` and `Lon` in decimal degrees (WGS 84). Coordinates outside −90…90 / −180…180,
NaN and infinities return an error matching `kmw.ErrInvalidArgument` before any request. Stations have a
`Location()` method, so a search result can be passed on directly:

```go
stations, err := client.Stations.Search(ctx, berlin, &kmw.StationSearchOptions{Radius: 10})
if err == nil && len(stations) > 0 {
	forecast, err := client.Forecast.Trend14Days(ctx, stations[0].Location(), nil)
	// ...
}
```

### One location, many calls

`client.Location` fixes the location once. The returned `*kmw.LocationClient` has the same methods without the location argument (including the `...Raw` variants) and sends exactly the same requests:

```go
berlin, err := client.Location(kmw.Location{Lat: 52.52, Lon: 13.41})
if err != nil {
	log.Fatal(err) // out-of-range coordinates, checked here once
}
current, err := berlin.Current(ctx, nil)
days, err := berlin.Forecast.ThreeDay(ctx, nil)
hourly, err := berlin.Forecast.Standard(ctx, kmw.Forecast1h, nil)
stations, err := berlin.Stations.Search(ctx, &kmw.StationSearchOptions{Radius: 10})
sun, err := berlin.Tools.Astronomy(ctx)
```

## Raw responses

By default, responses are normalized. The `...Raw` variants return the body exactly as the API sent it, as `json.RawMessage`:

```go
body, err := client.Forecast.StandardRaw(ctx, berlin, kmw.Forecast1h, nil)
// "data" may be an array or an object map, as documented in the spec.
```

Raw variants exist for every documented endpoint: `CurrentRaw`, `Forecast.StandardRaw`, `AdvancedRaw`, `ThreeDayRaw`,
`Trend14DaysRaw`, `Stations.SearchRaw`, `LatestRaw`, `ObservationsRaw` (all time steps) and `Tools.AstronomyRaw`.
Arguments are still validated, and units are still sent. Only a body that is not JSON returns an `*kmw.InvalidResponseError`.

## Units

Forecasts and current weather use the client's units (default `kmw.Metric`). You can override them per call:

```go
client, _ := kmw.NewClient(kmw.WithUnits(kmw.Imperial))
f, _ := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, nil) // f.SystemOfUnits == kmw.Imperial
m, _ := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, &kmw.UnitOptions{Units: kmw.Metric})
```

| Quantity | `Metric` | `Imperial` |
| --- | --- | --- |
| Temperature | °C | °F |
| Wind speed and gusts (forecast, current) | **m/s**, not km/h | mph |
| Precipitation | mm | inch |
| Snow amount (`SnowAmount*`) | mm water equivalent ¹ | inch water equivalent ¹ |
| Snow height (forecast) | m | inch |
| Global radiation (forecast) | Wh/m² | Wh/m² |
| Sunshine (`SunHours`) | h | h |

¹ The spec gives `kg/m²`, which is the water equivalent and not snow depth. 1 mm of water equivalent is very roughly 1 cm of fresh snow, but the ratio varies a lot. `snowAmount` covers one forecast time step, i.e. the preceding 1, 3 or 6 hours. `snowAmount6h`/`12h`/`24h` cover their named windows. The spec does not state the window of `snowAmount`. Live data from November 2026 confirm it: six hourly values add up to `snowAmount6h`.

**Station observations ignore units.** They are always metric with wind in **knots**,
snow height in **cm**, and global radiation in kJ/m² (24 h: J/cm²).

### Unit helpers

```go
kmw.Round(kmw.MpsToKmh(4.2), 1)  // 15.1
kmw.Round(kmw.KnotsToKmh(10), 0) // 19
kmw.ClassifyWmoCode(63)          // kmw.WmoRain, true
```

Conversions: `KnotsToKmh`, `KnotsToMps`, `KnotsToMph`, `MpsToKmh`, `MpsToKnots`, `MphToKmh`, `KmhToMps`,
`CelsiusToFahrenheit`, `FahrenheitToCelsius`, `MmToInch`, `InchToMm`. `Round(x, digits)` rounds half up, like JavaScript's `Math.round`.
`ClassifyWmoCode` maps a WMO present-weather code (0–99, the `WmoCode` forecast field) to a `kmw.WmoCategory`
(`WmoNone`, `WmoFog`, `WmoDrizzle`, `WmoRain`, `WmoSnow`, `WmoShowers`, `WmoThunderstorm`, …); it returns `false` for other values.

## Errors

| Error | When |
| --- | --- |
| `kmw.ErrMissingAPIKey` | No API key configured. Returned before any request. |
| `kmw.ErrInvalidArgument` | Invalid option or argument (coordinates, time steps, IDs). Returned before any request. |
| `*kmw.BadRequestError` (400) | Invalid parameters |
| `*kmw.AuthenticationError` (401) | Missing, invalid or expired key |
| `*kmw.PermissionDeniedError` (403) | Your plan does not include the endpoint, location or station |
| `*kmw.NotFoundError` (404) | Unknown station or resource |
| `*kmw.RateLimitError` (429) | Rate limit hit. `RetryAfter` holds a `time.Time` (zero if not sent). |
| `*kmw.ServerError` (5xx) | API failure |
| `*kmw.APIError` | Every HTTP error, including the ones above: `StatusCode`, `URL`, `Problem` (RFC 7807 body), `Body`, `RateLimit` |
| `*kmw.TimeoutError` | No response within the per-attempt timeout |
| `*kmw.ConnectionError` | Network failure (DNS, TLS, connection reset) |
| `*kmw.InvalidResponseError` | Response body is not the expected JSON |

Use `errors.Is` for the sentinel errors and `errors.As` for the types:

```go
_, err := client.Stations.Aggregates(ctx, "10637", kmw.Observations1h, nil)
var rateLimited *kmw.RateLimitError
var apiErr *kmw.APIError
switch {
case errors.As(err, &rateLimited):
	fmt.Println("try again at", rateLimited.RetryAfter)
case errors.As(err, &apiErr):
	fmt.Println("HTTP", apiErr.StatusCode, apiErr.Problem)
case errors.Is(err, context.Canceled):
	// your context was cancelled
case err != nil:
	log.Fatal(err)
}
```

Error messages never contain your API key or enterprise credentials. They are sent only in a header (`X-API-Key` or
`Authorization`), never in a URL, and are removed when a redirect leads to another host.

## Timeouts, retries and cancellation

```go
client, err := kmw.NewClient(
	kmw.WithTimeout(5*time.Second), // per attempt, default 10 s
	kmw.WithRetry(kmw.RetryConfig{Retries: 2, MinDelay: 500 * time.Millisecond, MaxDelay: 10 * time.Second}),
	// or simply kmw.WithRetries(2) with the default delays
)

ctx, cancel := context.WithTimeout(context.Background(), 30*time.Second)
defer cancel()
forecast, err := client.Forecast.Standard(ctx, berlin, kmw.Forecast1h, nil)
```

Retries are **off by default** because plans have a daily request limit. When enabled, retries apply to connection errors, timeouts,
HTTP 500/502/503/504 and HTTP 429. A 429 is retried only if `x-ratelimit-retry-after` lies within `MaxDelay`.
Backoff is exponential with jitter: `min(MaxDelay, MinDelay·2^attempt)`, multiplied by a random factor between 0.5 and 1.

The context covers the whole call, including retry waits. When it is cancelled or its deadline passes, the call returns
at once with an error that matches `context.Canceled` or `context.DeadlineExceeded` (not a `*kmw.TimeoutError`).

## Rate limit

```go
client.Current(ctx, berlin, nil)
if rl := client.RateLimit(); rl != nil && rl.Remaining != nil {
	fmt.Println(*rl.Remaining, "requests left") // RetryAfter is set after a 429
}
```

`RateLimit()` returns a copy of the headers of the most recent response that had any, or `nil`. It is safe to call from several goroutines.

## Experimental: climate time series and weather photos

The client also offers two modules for endpoints that the kachelmannwetter.com website uses.
**They are not part of the documented v02 API.** They may change or disappear without notice
and are not covered by the module's compatibility promise.

### `client.Experimental.Climate`

This module lives under `client.Experimental` because it does not work with regular API keys yet.

Climate stations, warming stripes, heatmaps and daily comparisons as shown on the website's climate time-series page.
Requests send **your own API key**. In a live test (November 2026) the API **rejected a customer key with HTTP 403** (`*kmw.PermissionDeniedError`), so this module currently only works with keys the API accepts for these endpoints.

```go
climate := client.Experimental.Climate
hits, err := climate.Search(ctx, "Potsdam")
if err != nil || len(hits) == 0 {
	log.Fatal("no climate station found", err)
}
id := hits[0].Name
stripes, err := climate.Stripes(ctx, id, kmw.ClimateStripesOptions{
	ClimateChartOptions: kmw.ClimateChartOptions{Param: kmw.ClimateMeanTemperature, Type: "difference", Reference: "1961-1990"},
	By:                  "byYear",
})
// stripes.Matrix: []kmw.ClimateCell{Year, Index, Value}   (tlmean °C, rrsum mm, shsum h)

climate.Stations(ctx, "DE")
climate.Station(ctx, id) // details, capabilities, records
climate.Heatmap(ctx, id, kmw.ClimateHeatmapOptions{
	ClimateChartOptions: kmw.ClimateChartOptions{Param: kmw.ClimatePrecipitation}, By: "byMonth", Year: 2024,
})
climate.Spaghetti(ctx, id, kmw.ClimateSpaghettiOptions{
	ClimateChartOptions: kmw.ClimateChartOptions{Param: kmw.ClimateMeanTemperature}, ComparedYears: []int{2024, 2003}, // at most 5
})
```

Field names follow the website's responses, including snake_case JSON fields.

### `client.Photos`

Read-only access to the community weather photos. No API key is sent.

```go
counts, err := client.Photos.Counts(ctx) // map["2026-11-27"]42
photos, err := client.Photos.List(ctx, kmw.PhotoListOptions{From: "2026-11-27", To: "2026-11-28", Units: kmw.Metric})
photo, err := client.Photos.Get(ctx, photos[0].ID)
```

Photos are licensed to Kachelmann GmbH and include personal data (uploader names, locations).
Respect copyright and data-protection law; do not republish them without permission.
Liking, uploading and view counting need a user account and are not supported.

## Known limitations

- The spec does not state the time window of `snowAmount`. The SDK documents the observed behaviour, one time step (see [Units](#units)).
- `Tools.WeatherSymbol` works without an API key (checked live in November 2026), so `WeatherSymbolURL()` can be used in `<img src>`.
- The station search allows a `Radius` of at most 25 km (HTTP 403 above). The spec does not mention this limit. The SDK does not block larger values because the limit may depend on the plan. Compare against `kmw.StationSearchMaxRadius` yourself.
- The 3-day forecast also returns `precProb`, `precProb1mm` and `precProb10mm` (in %), which the spec does not document. They are typed as optional.
- Which forecast `Model` values your plan may request is not documented. Unknown model names are passed through. `Model` is only a parameter of `Forecast.ThreeDay`; `Forecast.Standard` and `Forecast.Advanced` have no model choice.
- Real responses can differ from the spec; please [open an issue](https://github.com/styler2go/kmw-sdk/issues) if they do.

## Development

```sh
cd go
gofmt -l .
go vet ./...
go test -race ./...
```

The tests run against mocks and the shared fixtures in [`../conformance`](../conformance), so they need no API key.
Live tests are opt-in and read-only (about 15 requests):

```sh
KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=... go test -run Live -v ./...
```

See [CONTRIBUTING.md](https://github.com/styler2go/kmw-sdk/blob/main/CONTRIBUTING.md). Security issues: see [SECURITY.md](https://github.com/styler2go/kmw-sdk/blob/main/SECURITY.md).

## Versioning

All SDKs in this repository share major.minor: version X.Y has the same features in every language.
The patch version counts fixes for this SDK only. See [Versioning](../CONTRIBUTING.md#versioning).

## License

[MIT](LICENSE)
