# Security policy

## Supported versions

Only the latest minor release receives fixes.

## Reporting a vulnerability

Please report vulnerabilities privately through
[GitHub private vulnerability reporting](https://github.com/styler2go/kmw-sdk/security/advisories/new),
not in public issues. You will get an answer within a week.

Never include a real API key in a report. If you exposed a key, revoke it in the
[Meteologix account portal](https://accounts.meteologix.com/subscriptions) ("Manage API Keys").

## How the client handles your key

- The key is sent only in the `X-API-Key` header over HTTPS, never in URLs, error messages or logs.
- Custom `headers` cannot set or override `X-API-Key` or `Authorization`.
- The experimental photo endpoints never receive the key.
- The client has no runtime dependencies. Releases are published from GitHub Actions with npm provenance.
