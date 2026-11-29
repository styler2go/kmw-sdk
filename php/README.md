# kmw/sdk

**Documentation:** [styler2go.github.io/kmw-sdk](https://styler2go.github.io/kmw-sdk/) – guides with examples in every language, and the API reference.

Typed, dependency-free PHP client for the
[Kachelmannwetter / Meteologix weather API](https://api.kachelmannwetter.com/v02/_doc.json) (v02).

- Covers every documented endpoint: current weather, forecasts, station observations, astronomy and weather symbols.
- Results are arrays with [PHPStan array shapes](src/Shapes.php); the comments name the unit of every value.
- Normalized responses: collections are always lists or maps (the API mixes the two), and numeric strings become numbers. Every documented endpoint also has a `...Raw()` method that returns the unmodified response.
- Typed exceptions, optional retries, timeouts and rate-limit info.
- PHP 8.3+, only `ext-curl` and `ext-json`. Any PSR-18 client can be plugged in instead of curl.

> This is an unofficial client. It is not affiliated with Kachelmann GmbH or Meteologix AG.
> Using the API requires your own subscription and API key; their
> [terms of service](https://accounts.meteologix.com/static/api-nutzungsbedingungen) apply.

## Install

```sh
composer require kmw/sdk
```

## Quickstart

```php
<?php

use Kmw\Sdk\Kachelmann;

require __DIR__ . '/vendor/autoload.php';

// Reads the KACHELMANN_API_KEY environment variable; or pass `apiKey: '…'`.
$client = new Kachelmann();

$location = ['lat' => 52.52, 'lon' => 13.41];

$current = $client->current($location);
echo $current['data']['temp']['value'] ?? '?', " °C\n";

$forecast = $client->forecast->threeDay($location);
foreach ($forecast['data'] as $day) {
    echo $day['dateTime'], ' ', $day['tempMin'] ?? '?', '–', $day['tempMax'] ?? '?', ' °C ', $day['weatherSymbol'] ?? '', "\n";
}
```

Get an API key in the [Meteologix account portal](https://accounts.meteologix.com/subscriptions)
under "Manage API Keys". The Hobby plan allows two locations, 120 requests per minute and 700 per day.

All constructor options are named arguments:

```php
$client = new Kachelmann(
    apiKey: '…',              // default: KACHELMANN_API_KEY
    units: 'metric',          // or 'imperial'
    timeout: 10.0,            // seconds per attempt, 0 = no timeout
    retry: 2,                 // or new RetryOptions(...); default: no retries
    headers: ['User-Agent' => 'my-app/1.0'],
    baseUrl: 'https://api.kachelmannwetter.com/v02',
    transport: null,          // default: CurlTransport
);
```

Invalid options throw `Kmw\Sdk\Exception\InvalidArgumentException` right away.

### Plans and API locations

Depending on the subscription, a key works worldwide or only for the **API locations** set in the account portal
(Hobby / Smart-Home plans: at most two). Set them under "Manage API locations" in the
[subscription list](https://accounts.meteologix.com/subscriptions) before the first request.
The API has no endpoint to read these locations, so the client cannot check a location before sending a request.
A request outside your locations, or for a station your plan does not cover, fails with a `PermissionDeniedException` (HTTP 403).
`getProblem()` contains the API's explanation; the message contains it too, followed by a hint to check the API locations:

```php
use Kmw\Sdk\Exception\PermissionDeniedException;

try {
    $client->forecast->threeDay(['lat' => 48.14, 'lon' => 11.58]);
} catch (PermissionDeniedException $e) {
    echo 'Not covered by this key: ', $e->getMessage(), "\n";
    $problem = $e->getProblem(); // decoded RFC 7807 body, e.g. ['title' => 'Forbidden', 'detail' => '…']
}
```

### Enterprise authentication (Basic / Bearer)

The API also documents HTTP Basic and Bearer authentication, but only
"for internal and enterprise use". **Use it only if Meteologix told you to**; everyone else uses an API key.

```php
use Kmw\Sdk\BasicAuth;
use Kmw\Sdk\BearerAuth;

$client = new Kachelmann(auth: new BearerAuth('<token from Meteologix>'));
// or: new BasicAuth('user', 'password')
// or: auth: ['type' => 'bearer', 'token' => '…']
```

With `auth`, the client sends an `Authorization` header instead of `X-API-Key`. Don't pass `apiKey` as well;
`KACHELMANN_API_KEY` is ignored. This SDK's tests check the headers only, not a live enterprise account.

## Endpoints

| Method | Endpoint | Returns |
| --- | --- | --- |
| `$client->current($loc)` | `GET /current/{lat}/{lon}` | Current values, keyed by parameter (`['data']['temp']['value']`) |
| `$client->forecast->standard($loc, '1h' \| '3h' \| '6h')` | `GET /forecast/…/standard/{steps}` | Standard parameter package |
| `$client->forecast->advanced($loc, '1h' \| '3h' \| '6h')` | `GET /forecast/…/advanced/{steps}` | Standard parameters plus min/max, cloud layers, radiation, snow, WMO code, symbol |
| `$client->forecast->threeDay($loc, minDays: ?, model: ?)` | `GET /forecast/…/3day` | Day and time-of-day summaries with risks |
| `$client->forecast->trend14Days($loc)` | `GET /forecast/…/trend14days` | 14-day trend with ranges and probabilities |
| `$client->stations->search($loc, radius: ?)` | `GET /station/search/{lat}/{lon}` | Nearby stations (`radius` and `distance` in km, `radius` at most 25) |
| `$client->stations->latest($id)` | `GET /station/{id}/observations/latest` | Latest values, keyed by parameter |
| `$client->stations->observations($id, '10min' \| '1h' \| '1d', threshold: ?)` | `GET /station/{id}/observations/{steps}` | Raw observations (6 h) or hourly (24 h) / daily (7 d) aggregates |
| `$client->tools->astronomy($loc)` | `GET /tools/astronomy/{lat}/{lon}` | Sun and moon times for 14 days |
| `$client->tools->weatherSymbol($symbol)` | `GET /tools/weatherSymbol/{symbol}.svg` | SVG markup (no API key needed) |
| `$client->tools->weatherSymbolUrl($symbol)` | – | Symbol URL for `<img src>` (no request) |

Every method accepts a named `timeout:` argument (seconds) that overrides the client's timeout for this call.
Forecasts and `current()` also accept `units:`.

```php
$observations = $client->stations->observations('10382', '1h', threshold: ['temp' => 0, 'windGust' => 30]);
```

## Locations

A location is an array with `lat` and either `lon` or `lng`, in decimal degrees (WGS 84), or a `Kmw\Sdk\Location`:

```php
use Kmw\Sdk\Location;

$client->current(['lat' => 52.52, 'lon' => 13.41]);
$client->current(['lat' => 52.52, 'lng' => 13.41]); // same request
$client->current(new Location(52.52, 13.41));       // validated on construction

[$station] = $client->stations->search(['lat' => 52.52, 'lon' => 13.41]);
$client->forecast->threeDay(Location::from($station)); // a station has lat/lon
```

Location arrays are typed as `array{lat, lon?, lng?}`; wrap arrays with more keys (such as a station) in `Location::from()`
to keep PHPStan happy. Coordinates outside −90…90 / −180…180 throw an `InvalidArgumentException` before any request.

### One location, many calls

`$client->location()` fixes the location once. The returned `Kmw\Sdk\LocationClient` has the same methods without the location argument (including the `...Raw` variants) and sends exactly the same requests:

```php
$berlin = $client->location(['lat' => 52.52, 'lon' => 13.41]); // validated here, once

$current = $berlin->current();
$days = $berlin->forecast->threeDay(units: 'imperial');
$hourly = $berlin->forecast->standard('1h');
$stations = $berlin->stations->search(radius: 10);
$sun = $berlin->tools->astronomy();
```

`$berlin->coordinates` holds the `Location`.

## Raw responses

By default, responses are normalized. The `...Raw()` methods return the decoded body exactly as the API sent it
(`json_decode(..., true)`):

```php
$forecast = $client->forecast->standardRaw($location, '1h');
// $forecast['data'] may be a list or a map, as documented in the spec.
```

Raw variants exist for every documented JSON endpoint: `currentRaw()`, `forecast->*Raw()`, `stations->*Raw()` and
`tools->astronomyRaw()`. Arguments are still validated, and units are still sent.

## Units

Forecasts and current weather use the client's `units` (default `'metric'`). You can override them per call:

```php
$client = new Kachelmann(units: 'imperial');
$f = $client->forecast->standard($location, '1h');                  // $f['systemOfUnits'] === 'imperial'
$m = $client->forecast->standard($location, '1h', units: 'metric');
```

| Quantity | `metric` | `imperial` |
| --- | --- | --- |
| Temperature | °C | °F |
| Wind speed and gusts (forecast, current) | **m/s**, not km/h | mph |
| Precipitation | mm | inch |
| Snow amount (`snowAmount*`) | mm water equivalent ¹ | inch water equivalent ¹ |
| Snow height (forecast) | m | inch |
| Global radiation (forecast) | Wh/m² | Wh/m² |
| Sunshine (`sunHours`) | h | h |

¹ The spec gives `kg/m²`, which is the water equivalent and not snow depth. 1 mm of water equivalent is very roughly 1 cm of fresh snow, but the ratio varies a lot. `snowAmount` covers one forecast time step, i.e. the preceding 1, 3 or 6 hours. `snowAmount6h`/`12h`/`24h` cover their named windows. The spec does not state the window of `snowAmount`. Live data from November 2026 confirm it: six hourly values add up to `snowAmount6h`.

**Station observations ignore `units`.** They are always metric with wind in **knots**,
snow height in **cm**, and global radiation in kJ/m² (24 h: J/cm²).

Conversion helpers are included as static methods of `Kmw\Sdk\Units`:

```php
use Kmw\Sdk\Units;
use Kmw\Sdk\WmoCategory;

Units::mpsToKmh(4.2, 1);    // 15.1
Units::knotsToKmh(10, 0);   // 19.0
Units::classifyWmoCode(63); // WmoCategory::Rain (null for unknown codes)
```

## Errors

Every exception implements `Kmw\Sdk\Exception\KachelmannException`:

| Exception | When |
| --- | --- |
| `MissingApiKeyException` | No API key configured. Thrown before any request. |
| `BadRequestException` (400) | Invalid parameters |
| `AuthenticationException` (401) | Missing, invalid or expired key |
| `PermissionDeniedException` (403) | Your plan does not include the endpoint, location or station |
| `NotFoundException` (404) | Unknown station or resource |
| `RateLimitException` (429) | Rate limit hit. `getRetryAfter()` returns a `DateTimeImmutable`. |
| `ServerException` (5xx) | API failure |
| `ApiException` | Base class of all HTTP errors: `getStatus()`, `getUrl()`, `getProblem()` (RFC 7807 body), `getRateLimit()` |
| `TimeoutException` | No response within the timeout |
| `ConnectionException` | Network failure (DNS, TLS, connection reset) |
| `InvalidResponseException` | Response body is not the expected JSON |
| `InvalidArgumentException` | Invalid argument or option (coordinates out of range, unknown time steps). Thrown before any request. |

HTTP error messages look like `GET <url> failed with HTTP 403 (Forbidden: <detail>). <hint>`.

```php
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Exception\PermissionDeniedException;
use Kmw\Sdk\Exception\RateLimitException;

try {
    $client->stations->observations('10637', '1h');
} catch (RateLimitException $e) {
    echo 'Try again at ', $e->getRetryAfter()?->format(DATE_ATOM), "\n";
} catch (PermissionDeniedException) {
    echo "Not in your plan\n";
} catch (KachelmannException $e) {
    echo $e->getMessage(), "\n";
}
```

Error messages, `var_dump()` and `print_r()` output never contain your API key or enterprise credentials.
They are sent only in a header (`X-API-Key` or `Authorization`), never in a URL, and custom `headers` cannot override them.

## Timeouts and retries

```php
use Kmw\Sdk\RetryOptions;

$client = new Kachelmann(
    timeout: 5.0, // seconds per attempt, default 10
    retry: new RetryOptions(retries: 2, minDelay: 0.5, maxDelay: 10.0), // or simply `retry: 2`
);

$forecast = $client->forecast->standard($location, '1h', timeout: 2.0);
```

Retries are **off by default** because plans have a daily request limit. When enabled, retries apply to connection errors, timeouts,
HTTP 500/502/503/504 and HTTP 429. A 429 is retried only if `x-ratelimit-retry-after` lies within `maxDelay`.
Backoff is exponential with jitter. `RetryOptions` accepts a `sleep` closure, e.g. for tests or async runtimes.

## Rate limit

```php
$client->current($location);
$rateLimit = $client->rateLimit(); // RateLimit{limit: 700, remaining: 623} from the last response, or null
$rateLimit?->retryAfter;           // DateTimeImmutable after a 429
```

## HTTP transports and PSR-18

The default `CurlTransport` does not follow redirects and only allows `http` and `https`.
Extra curl options (proxy, CA bundle, …) can be passed to it:

```php
use Kmw\Sdk\Http\CurlTransport;

$client = new Kachelmann(transport: new CurlTransport([CURLOPT_PROXY => 'http://proxy:3128']));
```

To use any PSR-18 client (Guzzle, Symfony HttpClient, …), install `psr/http-client`, `psr/http-factory` and
`psr/http-message` (usually already present) and wrap the client with a PSR-17 request factory:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Kmw\Sdk\Http\Psr18Transport;

$client = new Kachelmann(transport: new Psr18Transport(new Client(['timeout' => 10]), new HttpFactory()));
```

The per-request timeout is enforced by `CurlTransport` only; configure timeouts on your PSR-18 client.
PSR-18 network errors become `ConnectionException`. You can also implement `Kmw\Sdk\Http\Transport` yourself.

## Experimental: climate time series and weather photos

The client also offers two modules for endpoints that the kachelmannwetter.com website uses.
**They are not part of the documented v02 API.** They may change or disappear without notice
and are not covered by semver.

### `$client->experimental->climate`

This module lives under `experimental` because it does not work with regular API keys yet.

Climate stations, warming stripes, heatmaps and daily comparisons as shown on the website's climate time-series page.
Requests send **your own API key**. In a live test (November 2026) the API **rejected a customer key with HTTP 403** (`PermissionDeniedException`), so this module currently only works with keys the API accepts for these endpoints.

```php
$climate = $client->experimental->climate;

$hit = $climate->search('Potsdam')[0] ?? throw new RuntimeException('No climate station found');
$stripes = $climate->stripes($hit['name'], param: 'tlmean', type: 'difference', reference: '1961-1990');
// $stripes['matrix']: list of [year, categoryIndex, value]   (tlmean °C, rrsum mm, shsum h)

$climate->stations('DE');
$climate->station($hit['name']); // details, capabilities, records
$climate->heatmap($hit['name'], param: 'rrsum', by: 'byMonth', year: 2024);
$climate->spaghetti($hit['name'], param: 'tlmean', comparedYears: [2024, 2003]); // at most 5 years
```

Responses are passed through mostly unchanged, including snake_case fields.

### `$client->photos`

Read-only access to the community weather photos. No API key is sent.

```php
$counts = $client->photos->counts(); // ['2026-11-27' => 42, …]
$photos = $client->photos->list(from: '2026-11-27', to: new DateTimeImmutable('2026-11-28'), units: 'metric');
$photo = isset($photos[0]) ? $client->photos->get($photos[0]['id']) : null;
```

Photos are licensed to Kachelmann GmbH and include personal data (uploader names, locations).
Respect copyright and data-protection law; do not republish them without permission.
Liking, uploading and view counting need a user account and are not supported.

## Known limitations

- The spec does not state the time window of `snowAmount`. The SDK documents the observed behaviour, one time step (see [Units](#units)).
- `tools->weatherSymbol()` works without an API key (checked live in November 2026), so `weatherSymbolUrl()` can be used in `<img src>`.
- The station search allows a `radius` of at most 25 km (HTTP 403 above). The spec does not mention this limit. The SDK does not block larger values because the limit may depend on the plan. Compare against `StationsResource::MAX_RADIUS` yourself.
- The 3-day forecast also returns `precProb`, `precProb1mm` and `precProb10mm` (in %), which the spec does not document. They are typed as optional.
- Which forecast `model` values your plan may request is not documented. Unknown model names are passed through. `model` is only a parameter of `forecast->threeDay()`; `forecast->standard()` and `forecast->advanced()` have no model choice.
- PHP arrays cannot tell an empty JSON object `{}` from an empty list `[]`; both decode to `[]`.
- The array shapes follow the OpenAPI spec. Real responses can still differ from the spec; please [open an issue](https://github.com/styler2go/kmw-sdk/issues) if they do.

## Development

```sh
composer install
composer test      # unit tests and the shared conformance suite (no network, no API key)
composer analyse   # PHPStan, level max
composer cs        # PER-CS code style
composer lint      # php -l
```

Live tests are opt-in and use your quota: `KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=… composer test:live`.

## Contributing

See [CONTRIBUTING.md](https://github.com/styler2go/kmw-sdk/blob/main/CONTRIBUTING.md). Security issues: see [SECURITY.md](https://github.com/styler2go/kmw-sdk/blob/main/SECURITY.md).

## Versioning

All SDKs in this repository share major.minor: version X.Y has the same features in every language.
The patch version counts fixes for this SDK only. See [Versioning](../CONTRIBUTING.md#versioning).

## License

[MIT](LICENSE)
