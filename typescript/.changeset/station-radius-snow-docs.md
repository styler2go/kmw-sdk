---
"kmw-sdk": patch
---

Export `STATION_SEARCH_MAX_RADIUS_KM` (25), the station search radius above which the API answers HTTP 403. The SDK still does not enforce it. Docs: `snowAmount` covers one forecast time step, which live data confirm; the README no longer calls its unit unconfirmed (the spec gives kg/m²); `model` exists only on `forecast.threeDay()`.
