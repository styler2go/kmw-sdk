// Package kmw is an unofficial client for the Kachelmannwetter API v02
// (https://api.kachelmannwetter.com/v02).
//
// Create a [Client] with [NewClient]. Without options it reads the API key
// from the KACHELMANN_API_KEY environment variable:
//
//	client, err := kmw.NewClient(kmw.WithAPIKey(os.Getenv("KACHELMANN_API_KEY")))
//	if err != nil {
//		log.Fatal(err)
//	}
//	forecast, err := client.Forecast.Standard(ctx, kmw.Location{Lat: 52.52, Lon: 13.405}, kmw.Forecast3h, nil)
//
// The endpoints are grouped like the API:
//
//   - [Client.Current]: current weather
//   - [Client.Forecast]: standard, advanced, three-day and 14-day forecasts
//   - [Client.Stations]: station search, latest values and observations
//   - [Client.Tools]: astronomy and weather symbols
//   - [Client.Photos]: community weather photos (experimental)
//   - [Client.Experimental]: climate time series (experimental)
//
// # Results
//
// Results are typed structs. The API serializes some collections as arrays
// and others as objects, sends some numbers as strings and leaves out
// fields; the client evens that out. Collections are always non-nil slices
// or maps, numeric strings become numbers, and values that may be missing
// are pointers. Units are noted in the field documentation. Every endpoint
// of the documented API also has a ...Raw variant that returns the response
// body unchanged as [encoding/json.RawMessage].
//
// # Errors
//
// HTTP errors are returned as [*APIError] or one of the more specific types
// [*BadRequestError], [*AuthenticationError], [*PermissionDeniedError],
// [*NotFoundError], [*RateLimitError] and [*ServerError]; use [errors.As].
// Network problems are [*TimeoutError] or [*ConnectionError], unexpected
// response bodies [*InvalidResponseError]. Invalid arguments wrap
// [ErrInvalidArgument] and are returned before any request is sent. A call
// that needs an API key returns [ErrMissingAPIKey] if none is configured.
// Error messages never contain credentials.
//
// # Retries and rate limits
//
// Retries are off by default. Enable them with [WithRetries] or
// [WithRetry]; rate-limited (429) requests, 500/502/503/504 responses,
// timeouts and connection errors are then retried with exponential backoff,
// honouring the API's x-ratelimit-retry-after header. [Client.RateLimit]
// returns the rate-limit headers of the latest response.
//
// This package is not affiliated with Kachelmann GmbH. You need your own API
// subscription, and the API's terms of use apply.
package kmw
