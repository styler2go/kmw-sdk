# Changelog

All notable changes to the Python package `kmw-sdk` are recorded here.
Releases are tagged `python/vX.Y.Z` in the monorepo. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## 0.2.0 - 2026-11-29

First release. It starts at 0.2.0 because all SDKs in the repository share major.minor, and 0.2 is
the feature level of the other SDKs (see "Versioning" in CONTRIBUTING.md).

### Added

- `kmw.Kachelmann`: synchronous client for the Kachelmannwetter API v02 with no runtime dependencies (standard library only).
  Covers current weather, forecasts (standard, advanced, three-day, 14-day trend), station search, latest observations
  and aggregates, astronomy and weather symbols.
- `kmw.AsyncKachelmann`: asynchronous client with the same methods, built on httpx (`pip install 'kmw-sdk[async]'`).
- `client.location()` returns a `LocationClient` (`AsyncLocationClient` for the async client) with every location-based
  endpoint for one fixed location, so the location is passed once. It validates the location immediately.
- Responses typed as `TypedDict`s, with the unit of every field in its docstring. Ships `py.typed`.
- Exceptions per HTTP status under `kmw.KachelmannError`, retries with backoff for 429 and 5xx, per-attempt timeouts
  (also per call) and rate-limit info.
- Optional raw responses, metric or imperial units, `lat`/`lon` or `lat`/`lng` locations, `KACHELMANN_API_KEY` fallback.
- Optional enterprise Basic and Bearer authentication.
- Unit conversion helpers and `classify_wmo_code` in `kmw.units`.
- `STATION_SEARCH_MAX_RADIUS_KM`: the station search radius limit of 25 km that the API enforces with HTTP 403. Not enforced by the SDK.
- Experimental `experimental.climate` and `photos` modules for endpoints outside the documented API.
