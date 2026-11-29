---
"kmw-sdk": minor
---

Add `client.location(coordinates)`: all location-based endpoints (`current`, `forecast.*`, `stations.search`, `tools.astronomy`) with the location already set, so it is passed once instead of on every call. It validates the location immediately and sends the same requests as the client's methods.
