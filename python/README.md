# kmw-sdk – Python client for the Kachelmannwetter API

**Documentation:** [styler2go.github.io/kmw-sdk](https://styler2go.github.io/kmw-sdk/) – guides with examples in every language, and the API reference.

Typed Python client for the
[Kachelmannwetter / Meteologix weather API](https://api.kachelmannwetter.com/v02/_doc.json) (v02).

- Covers every documented endpoint: current weather, forecasts, station observations, astronomy and weather symbols.
- A synchronous client (`kmw.Kachelmann`) with **no runtime dependencies**, and an asynchronous client (`kmw.AsyncKachelmann`) built on httpx.
- Responses are plain dicts typed as `TypedDict`s. The docstring of every field names its unit. The package ships `py.typed` and passes `mypy --strict`.
- Normalized responses: collections are always lists or dicts (the API mixes the two), and numeric strings become numbers. Pass `raw=True` to get the unmodified body.
- An exception hierarchy for every failure, per-attempt timeouts, optional retries and rate-limit info.
- Python 3.10 or newer.

> This is an unofficial client. It is not affiliated with Kachelmann GmbH or Meteologix AG.
> Using the API requires your own subscription and API key; their
> [terms of service](https://accounts.meteologix.com/static/api-nutzungsbedingungen) apply.

## Install

```sh
pip install kmw-sdk            # synchronous client, standard library only
pip install 'kmw-sdk[async]'   # adds httpx for AsyncKachelmann
```

The distribution is called `kmw-sdk`; the import name is `kmw`.

## Quickstart

```python
import kmw

client = kmw.Kachelmann()  # reads KACHELMANN_API_KEY

# Pass the location with each call, as a (lat, lon) tuple ...
forecast = client.forecast.three_day((52.52, 13.41))

# ... or bind it once and leave it out of every call.
berlin = client.location((52.52, 13.41))
current = berlin.current()
forecast = berlin.forecast.three_day()
```

A location can also be a mapping such as `{"lat": 52.52, "lon": 13.41}`; see [Endpoints](#endpoints).

Get an API key in the [Meteologix account portal](https://accounts.meteologix.com/subscriptions)
under "Manage API Keys". The Hobby plan allows two locations, 120 requests per minute and 700 per day.

Fields the API may leave out are optional keys of the `TypedDict`s (use `.get()`); a value of `None` means the API sent `null`.

### Async quickstart

```python
import asyncio

import kmw


async def main() -> None:
    async with kmw.AsyncKachelmann() as client:
        berlin = client.location((52.52, 13.41))
        current, days = await asyncio.gather(
            berlin.current(),
            berlin.forecast.three_day(),
        )
        print(current["data"]["temp"]["value"], days["data"][0]["tempMax"])


asyncio.run(main())
```

`AsyncKachelmann` has the same methods, arguments and return types as `Kachelmann`; every call that sends a request is a coroutine
(`tools.weather_symbol_url()` sends none and stays a plain method). It needs httpx (`pip install 'kmw-sdk[async]'`);
without it, `AsyncKachelmann()` raises an `ImportError` that says so, while `import kmw` and the synchronous client keep working.
Close the client with `await client.aclose()` or use it as an async context manager.

### Client options

```python
client = kmw.Kachelmann(
    api_key=key,  # default: $KACHELMANN_API_KEY
    units="imperial",  # default: "metric"
    timeout=5,  # seconds per attempt, default 10, 0 disables
    retry=2,  # default: 0 (off), or kmw.RetryOptions(...)
    headers={"User-Agent": "my-app/1.0"},
    transport=kmw.UrllibTransport(proxies={}),  # or your own object with send()
)
```

All options are keyword-only. Invalid options raise `kmw.InvalidArgumentError` (a `ValueError`).
`headers` cannot set `X-API-Key`, `Authorization` or `Accept`; those headers are dropped.
The default transports use the environment's proxy settings and the system certificates; pass
`kmw.UrllibTransport(proxies=..., ssl_context=...)` or `kmw.HttpxTransport(httpx.AsyncClient(...))` to change that.
`Kachelmann` is also a context manager; `close()` releases the transport if it has a `close()` method.

### Plans and API locations

Depending on the subscription, a key works worldwide or only for the **API locations** set in the account portal
(Hobby / Smart-Home plans: at most two). Set them under "Manage API locations" in the
[subscription list](https://accounts.meteologix.com/subscriptions) before the first request.
The API has no endpoint to read these locations, so the client cannot check a location before sending a request.
A request outside your locations, or for a station your plan does not cover, raises a `kmw.PermissionDeniedError` (HTTP 403).
`problem` holds the API's explanation; the message contains it too, followed by a hint to check the API locations
(`kmw.PERMISSION_DENIED_HINT`):

```python
try:
    client.forecast.three_day({"lat": 48.14, "lon": 11.58})
except kmw.PermissionDeniedError as error:
    print("not covered by this key:", error)
```

### Enterprise authentication (Basic / Bearer)

The API also documents HTTP Basic and Bearer authentication, but only
"for internal and enterprise use". **Use it only if Meteologix told you to**; everyone else uses an API key.

```python
client = kmw.Kachelmann(auth=kmw.BearerAuth(token))
# or: kmw.Kachelmann(auth=kmw.BasicAuth(username, password))
```

With enterprise auth the client sends an `Authorization` header instead of `X-API-Key`. Don't pass `api_key` as well
(`InvalidArgumentError`); `KACHELMANN_API_KEY` is ignored. Secrets are left out of `repr()`. This SDK's tests check the
headers only, not a live enterprise account.

## Endpoints

| Method | Endpoint | Returns |
| --- | --- | --- |
| `client.current(loc)` | `GET /current/{lat}/{lon}` | `CurrentWeather`: current values, keyed by parameter (`["data"]["temp"]`) |
| `client.forecast.standard(loc, steps)` | `GET /forecast/…/standard/{steps}` | `StandardForecast`. `steps`: `"1h"`, `"3h"`, `"6h"` |
| `client.forecast.advanced(loc, steps)` | `GET /forecast/…/advanced/{steps}` | `AdvancedForecast`: standard parameters plus min/max, cloud layers, radiation, snow, WMO code, symbol |
| `client.forecast.three_day(loc, *, min_days, model)` | `GET /forecast/…/3day` | `ThreeDayForecast`: day and time-of-day summaries with risks |
| `client.forecast.trend_14_days(loc)` | `GET /forecast/…/trend14days` | `Trend14Days`: 14-day trend with ranges and probabilities |
| `client.stations.search(loc, *, radius)` | `GET /station/search/{lat}/{lon}` | `list[StationInformation]`: nearby stations (`radius` and `distance` in km, `radius` at most 25) |
| `client.stations.latest(station_id)` | `GET /station/{id}/observations/latest` | `StationLatest`: latest values, keyed by parameter |
| `client.stations.observations(station_id, steps, *, threshold)` | `GET /station/{id}/observations/{steps}` | `"10min"`: `StationObservations` (raw values, 6 h); `"1h"`/`"1d"`: `StationAggregates` (24 h / 7 days) |
| `client.tools.astronomy(loc)` | `GET /tools/astronomy/{lat}/{lon}` | `Astronomy`: sun and moon times for 14 days |
| `client.tools.weather_symbol(symbol)` | `GET /tools/weatherSymbol/{symbol}.svg` | SVG markup (`str`) |
| `client.tools.weather_symbol_url(symbol)` | – | Symbol URL for `<img src>` (no request) |

All response types live in `kmw.types`. Forecasts and current weather accept `units=`; every method accepts `timeout=`
(seconds, overrides the client's timeout for this call; `0` disables it). The return type of `stations.observations()`
follows the literal time step, so type checkers know whether you get raw values or aggregates.
Station observations accept thresholds, sent as `threshold[name]=value`:

```python
obs = client.stations.observations("10637", "1h", threshold={"temp": 0})
# obs["data"][i]["thresholds"]["temp"]["countAbove"]
```

A location is a mapping with `lat` and `lon` (or `lng`) in decimal degrees (WGS 84), or a `(lat, lon)` tuple.
Coordinates outside −90…90 / −180…180, NaN, infinities, non-numbers and a `lon` that conflicts with `lng`
raise `kmw.InvalidArgumentError` before any request. Other keys are ignored, so a station from a search can be passed on directly:

```python
stations = client.stations.search(berlin, radius=10)
if stations:
    trend = client.forecast.trend_14_days(stations[0])
```

### One location, many calls

`client.location()` fixes the location once. The returned `kmw.LocationClient` has the same methods as the client,
without the location argument, and sends exactly the same requests:

```python
berlin = client.location((52.52, 13.41))  # (lat, lon)

current = berlin.current()
days = berlin.forecast.three_day(units="imperial")
hourly = berlin.forecast.standard("1h")
nearest = berlin.stations.search(radius=10)
sun = berlin.tools.astronomy()
```

The location is validated when `client.location()` is called. `berlin.coordinates` holds it as `{"lat": ..., "lon": ...}`.
`AsyncKachelmann.location()` returns a `kmw.AsyncLocationClient` with the same methods as coroutines.

## Raw responses

By default, responses are normalized. Pass `raw=True` to get the body exactly as the API sent it (typed as `Any`):

```python
body = client.forecast.standard(berlin, "1h", raw=True)
# body["data"] may be a list or an object map, as documented in the spec.
```

`raw` is available on every documented endpoint: `current`, `forecast.*`, `stations.*` and `tools.astronomy`,
and on the same methods of a location client. Arguments are still validated, and units are still sent.
Only a body that is not JSON raises `kmw.InvalidResponseError`.

## Units

Forecasts and current weather use the client's units (default `"metric"`). You can override them per call:

```python
client = kmw.Kachelmann(units="imperial")
f = client.forecast.standard(berlin, "1h")  # f["systemOfUnits"] == "imperial"
m = client.forecast.standard(berlin, "1h", units="metric")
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

**Station observations ignore units.** They are always metric with wind in **knots**,
snow height in **cm**, and global radiation in kJ/m² (24 h: J/cm²).

### Unit helpers

```python
from kmw import units

units.mps_to_kmh(4.2, 1)  # 15.1
units.knots_to_kmh(10, 0)  # 19.0
units.classify_wmo_code(63)  # "rain"
```

Conversions: `knots_to_kmh`, `knots_to_mps`, `knots_to_mph`, `mps_to_kmh`, `mps_to_knots`, `mph_to_kmh`, `kmh_to_mps`,
`celsius_to_fahrenheit`, `fahrenheit_to_celsius`, `mm_to_inch`, `inch_to_mm`. The optional second argument rounds half up
to that many digits, like JavaScript's `Math.round` (not Python's banker's rounding).
`classify_wmo_code` maps a WMO present-weather code (0–99, the `wmoCode` forecast field) to a category
(`"none"`, `"fog"`, `"drizzle"`, `"rain"`, `"snow"`, `"showers"`, `"thunderstorm"`, …); it returns `None` for other values.

## Errors

| Exception | When |
| --- | --- |
| `kmw.MissingAPIKeyError` | No API key configured. Raised before any request. |
| `kmw.InvalidArgumentError` | Invalid option or argument (coordinates, time steps, IDs). Raised before any request. Also a `ValueError`. |
| `kmw.BadRequestError` (400) | Invalid parameters |
| `kmw.AuthenticationError` (401) | Missing, invalid or expired key |
| `kmw.PermissionDeniedError` (403) | Your plan does not include the endpoint, location or station |
| `kmw.NotFoundError` (404) | Unknown station or resource |
| `kmw.RateLimitError` (429) | Rate limit hit. `retry_after` holds an aware `datetime` (or `None`). |
| `kmw.ServerError` (5xx) | API failure |
| `kmw.APIError` | Base class of every HTTP error, including the ones above: `status`, `method`, `url`, `problem` (RFC 7807 body), `body`, `rate_limit` |
| `kmw.APITimeoutError` | No response within the per-attempt timeout |
| `kmw.APIConnectionError` | Network failure (DNS, TLS, connection reset) |
| `kmw.InvalidResponseError` | Response body is not the expected JSON |

Every exception derives from `kmw.KachelmannError`:

```python
try:
    client.stations.observations("10637", "1h")
except kmw.RateLimitError as error:
    print("try again at", error.retry_after)
except kmw.APIError as error:
    print("HTTP", error.status, error.problem)
except kmw.KachelmannError:
    raise
```

Error messages never contain your API key or enterprise credentials. They are sent only in a header (`X-API-Key` or
`Authorization`), never in a URL, and redirects are not followed.

## Timeouts and retries

```python
client = kmw.Kachelmann(
    timeout=5,  # seconds per attempt, default 10
    retry=kmw.RetryOptions(retries=2, min_delay=0.5, max_delay=10),
    # or simply retry=2 with the default delays
)
forecast = client.forecast.standard(berlin, "1h", timeout=30)  # this call only
```

Retries are **off by default** because plans have a daily request limit. When enabled, retries apply to connection errors, timeouts,
HTTP 500/502/503/504 and HTTP 429. A 429 is retried only if `x-ratelimit-retry-after` lies within `max_delay`.
Backoff is exponential with jitter: `min(max_delay, min_delay·2^attempt)`, multiplied by a random factor between 0.5 and 1.
The async client waits with `asyncio.sleep`, so cancelling the task (for example with `asyncio.timeout()`) stops the call at once.

## Rate limit

```python
client.current(berlin)
info = client.rate_limit
if info is not None and info.remaining is not None:
    print(info.remaining, "requests left")  # retry_after is set after a 429
```

`rate_limit` holds the headers of the most recent response that had any, or `None`.

## Experimental: climate time series and weather photos

The client also offers two modules for endpoints that the kachelmannwetter.com website uses.
**They are not part of the documented v02 API.** They may change or disappear without notice
and are not covered by the package's compatibility promise. They have no `raw` option.

### `client.experimental.climate`

This module lives under `client.experimental` because it does not work with regular API keys yet.

Climate stations, warming stripes, heatmaps and daily comparisons as shown on the website's climate time-series page.
Requests send **your own API key**. In a live test (November 2026) the API **rejected a customer key with HTTP 403** (`kmw.PermissionDeniedError`), so this module currently only works with keys the API accepts for these endpoints.

```python
climate = client.experimental.climate
hits = climate.search("Potsdam")
station_id = hits[0]["name"]
stripes = climate.stripes(station_id, param="tlmean", type="difference", reference="1961-1990")
# stripes["matrix"]: [year, category index, value]   (tlmean °C, rrsum mm, shsum h)

climate.stations("DE")
climate.station(station_id)  # details, capabilities, records
climate.heatmap(station_id, param="rrsum", by="byMonth", year=2024)
climate.spaghetti(station_id, param="tlmean", compared_years=[2024, 2003])  # at most 5
```

Field names follow the website's responses, including snake_case fields.

### `client.photos`

Read-only access to the community weather photos. No API key is sent.

```python
counts = client.photos.counts()  # {"2026-11-27": 42, ...}
photos = client.photos.list("2026-11-27", "2026-11-28", units="metric")  # str, date or datetime
photo = client.photos.get(photos[0]["id"])
```

Photos are licensed to Kachelmann GmbH and include personal data (uploader names, locations).
Respect copyright and data-protection law; do not republish them without permission.
Liking, uploading and view counting need a user account and are not supported.

## Known limitations

- The spec does not state the time window of `snowAmount`. The SDK documents the observed behaviour, one time step (see [Units](#units)).
- `tools.weather_symbol()` works without an API key (checked live in November 2026), so `weather_symbol_url()` can be used in `<img src>`.
- The station search allows a `radius` of at most 25 km (HTTP 403 above). The spec does not mention this limit. The SDK does not block larger values because the limit may depend on the plan. Compare against `kmw.STATION_SEARCH_MAX_RADIUS_KM` yourself.
- The 3-day forecast also returns `precProb`, `precProb1mm` and `precProb10mm` (in %), which the spec does not document. They are typed as optional.
- Which forecast `model` values your plan may request is not documented. Unknown model names are passed through. `model` is only a parameter of `forecast.three_day()`; `forecast.standard()` and `forecast.advanced()` have no model choice.
- Real responses can differ from the spec; please [open an issue](https://github.com/styler2go/kmw-sdk/issues) if they do.

## Development

```sh
cd python
uv sync
uv run ruff check
uv run ruff format --check
uv run mypy
uv run pytest
```

The tests run against fake transports and the shared fixtures in [`conformance/`](https://github.com/styler2go/kmw-sdk/tree/main/conformance), so they need no API key.
Live tests are opt-in and read-only (about 15 requests):

```sh
KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=... uv run pytest tests/test_live.py -v
```

See [CONTRIBUTING.md](https://github.com/styler2go/kmw-sdk/blob/main/CONTRIBUTING.md). Security issues: see [SECURITY.md](https://github.com/styler2go/kmw-sdk/blob/main/SECURITY.md).

## Versioning

All SDKs in this repository share major.minor: version X.Y has the same features in every language.
The patch version counts fixes for this SDK only. See [Versioning](../CONTRIBUTING.md#versioning).

## License

[MIT](https://github.com/styler2go/kmw-sdk/blob/main/python/LICENSE)
