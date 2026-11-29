# Changelog

All notable changes to the Go module `github.com/styler2go/kmw-sdk/go` are recorded here.
Releases are tagged `go/vX.Y.Z` in the monorepo. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## 0.2.0 - 2026-11-29

### Added

- `Client.Location` returns a `LocationClient` with every location-based endpoint for one fixed location, so the location is passed once. It validates the location immediately.
- `StationSearchMaxRadius`: the station search radius limit of 25 km that the API enforces with HTTP 403. Not enforced by the SDK.

### Changed

- Docs: `snowAmount` covers one forecast time step (confirmed with live data); `model` exists only on the three-day forecast.

## 0.1.0 - 2026-11-29

### Added

- Client for the Kachelmannwetter API v02: current weather, forecasts (standard, advanced, three-day, 14-day trend),
  station search, latest observations and aggregates, astronomy and weather symbols.
- Typed errors per HTTP status, retries with backoff for 429 and 5xx, per-request timeouts and rate-limit info.
- Optional raw responses, metric or imperial units, `lat`/`lon` or `lat`/`lng` locations.
- Optional enterprise Basic and Bearer authentication.
- Experimental `climate` and `photos` modules for endpoints outside the documented API.
