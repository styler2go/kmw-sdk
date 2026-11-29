# Versioning

All SDKs share **major.minor**: version X.Y has the same features in every language. The patch version counts fixes
for one SDK only, so patch versions may differ between the languages.

- A new feature (endpoint, option, method) goes into every SDK, and every SDK gets the same new minor version
  (0.2.x → 0.3.0).
- A fix for one language raises only that SDK's patch version (e.g. TypeScript 0.2.0 → 0.2.1).
- A breaking change raises the minor version while the SDKs are on `0.x`, and the major version from `1.0` on, in every SDK.

The [experimental modules](experimental.md) are not covered by this promise.

## Changelogs

- [TypeScript](https://github.com/styler2go/kmw-sdk/blob/main/typescript/CHANGELOG.md)
- [Python](https://github.com/styler2go/kmw-sdk/blob/main/python/CHANGELOG.md)
- [Go](https://github.com/styler2go/kmw-sdk/blob/main/go/CHANGELOG.md)
- [PHP](https://github.com/styler2go/kmw-sdk/blob/main/php/CHANGELOG.md)

## Known limitations

- The spec does not state the time window of `snowAmount`. The SDKs document the observed behaviour, one time step
  (see [Units](units.md)).
- Which forecast models your plan may request is not documented (see [Forecasts](forecasts.md#three-day-forecast)).
- The station search radius is limited to 25 km in practice (see [Stations](current-and-stations.md#search)).
- The response types follow the OpenAPI spec. Real responses can still differ from it; please
  [open an issue](https://github.com/styler2go/kmw-sdk/issues) if they do.
