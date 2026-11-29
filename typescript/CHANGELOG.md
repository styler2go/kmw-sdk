# kmw-sdk

All notable changes are recorded here by [Changesets](https://github.com/changesets/changesets).

## 0.2.0

### Minor Changes

- [`d383c0f`](https://github.com/styler2go/kmw-sdk/commit/d383c0f13a4ab5f415ba80b35c2bb4f982200d87) Thanks [@styler2go](https://github.com/styler2go)! - Add `client.location(coordinates)`: all location-based endpoints (`current`, `forecast.*`, `stations.search`, `tools.astronomy`) with the location already set, so it is passed once instead of on every call. It validates the location immediately and sends the same requests as the client's methods.

## 0.1.1

### Patch Changes

- [`72abb30`](https://github.com/styler2go/kmw-sdk/commit/72abb30b04ebfecd6a8dfc3adec6540590ba6664) Thanks [@styler2go](https://github.com/styler2go)! - Export `STATION_SEARCH_MAX_RADIUS_KM` (25), the station search radius above which the API answers HTTP 403. The SDK still does not enforce it. Docs: `snowAmount` covers one forecast time step, which live data confirm; the README no longer calls its unit unconfirmed (the spec gives kg/m²); `model` exists only on `forecast.threeDay()`.

## 0.1.0

### Minor Changes

- Initial release: typed client for the Kachelmannwetter API v02 with typed errors, retries, timeouts and rate-limit info, optional raw responses, `{ lat, lon }` or `{ lat, lng }` locations, optional enterprise Basic/Bearer auth, plus experimental `climate` and `photos` modules.
