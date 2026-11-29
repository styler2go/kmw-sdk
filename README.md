# Kachelmannwetter API SDKs

**Documentation:** [styler2go.github.io/kmw-sdk](https://styler2go.github.io/kmw-sdk/) – guides with examples in every language, and the API reference.

Typed clients for the [Kachelmannwetter / Meteologix weather API](https://api.kachelmannwetter.com/v02/_doc.json) (v02).
Each SDK is written by hand for its language and covers the same features:

- every documented endpoint: current weather, forecasts, station observations, astronomy and weather symbols
- the unit of every value in the docs
- normalized responses (collections are always lists or maps, numeric strings become numbers), or the raw response on request
- typed errors, timeouts, optional retries and rate-limit info
- `{ lat, lon }` or `{ lat, lng }` locations, or a client bound to one location (`client.location(...)`)
- optional enterprise Basic / Bearer authentication
- experimental modules for climate time series and community weather photos

| Language | Directory | Package | Status |
| --- | --- | --- | --- |
| TypeScript / JavaScript | [`typescript/`](typescript) | `kmw-sdk` (npm) | released |
| Go | [`go/`](go) | `github.com/styler2go/kmw-sdk/go` (Go module) | released |
| PHP | [`php/`](php) | `kmw/sdk` (Composer) | not yet on Packagist |
| Python | [`python/`](python) | `kmw-sdk` (PyPI) | not yet on PyPI |

All SDKs share major.minor: version X.Y has the same features in every language; only the patch version differs.

> These are unofficial clients. They are not affiliated with Kachelmann GmbH or Meteologix AG.
> Using the API requires your own subscription and API key; their
> [terms of service](https://accounts.meteologix.com/static/api-nutzungsbedingungen) apply.

## Repository layout

| Path | Contents |
| --- | --- |
| `docs/api/_doc.json` | The OpenAPI spec, the source of truth for paths, fields and units |
| `conformance/` | Synthetic fixtures and test cases that every SDK must pass |
| `typescript/` | The TypeScript SDK |
| `go/` | The Go SDK |
| `php/` | The PHP SDK |
| `python/` | The Python SDK |
| `website/` | The [documentation site](https://styler2go.github.io/kmw-sdk/): guides and the generated API references |

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Security issues: see [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE)
