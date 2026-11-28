# Conformance suite

Language-neutral test cases that every SDK in this repository must pass. They pin
down the behaviour that users can observe: which HTTP request a call sends, how
the response is normalized, and which error a failure becomes.

| Path | Contents |
| --- | --- |
| `fixtures/*.json` | Synthetic API responses (made-up stations and values, never real data) |
| `cases/<area>.json` | Test cases, one JSON array per area |
| `results/<id>.json` | Golden results: the normalized value a call must return |
| `fixtures/captured/` | Real responses captured with your own key (gitignored, never commit) |

## A case

```json
{
  "id": "forecast-threeday-options",
  "description": "threeDay() sends the v2 media type, minDays and model",
  "client": { "units": "metric" },
  "call": { "method": "forecast.threeDay", "args": [{ "lat": 12.5, "lon": -30.25 }, { "minDays": 3, "model": "ICON" }] },
  "responses": [{ "status": 200, "fixture": "forecast-3day" }],
  "expect": {
    "requests": [{
      "path": "/v02/forecast/12.5/-30.25/3day",
      "query": { "units": "metric", "minDays": "3", "model": "ICON" },
      "headers": { "accept": "application/vnd.kmw.v2+json" }
    }],
    "golden": true
  }
}
```

### `client`

Options for the client, named as in the TypeScript SDK. Each SDK maps them to its
own idiom (for example `retry.minDelay` in milliseconds).

| Key | Meaning |
| --- | --- |
| `apiKey` | Omitted: `"test-key-not-real"`. `""` or `null`: no key. Runners must unset `KACHELMANN_API_KEY` |
| `auth` | Enterprise credentials: `{ "type": "basic", "username", "password" }` or `{ "type": "bearer", "token" }` |
| `units` | `"metric"` or `"imperial"` |
| `retry` | `{ "retries", "minDelay", "maxDelay" }`, delays in milliseconds |
| `headers` | Extra request headers |
| `baseUrl` | Base URL instead of `https://api.kachelmannwetter.com/v02` |
| `timeout` | Per-attempt timeout in milliseconds |

An invalid client option is expected to fail when the client is created; such
cases have an `InvalidArgument` error and no requests.

### `call`

`method` is the dotted path of the call in the TypeScript SDK, for example
`current`, `forecast.standard`, `stations.observations`, `tools.weatherSymbolUrl`,
`experimental.climate.spaghetti`, `photos.list` or `units.knotsToKmh`.
`args` are its positional arguments. The last object holds the options, again
named as in TypeScript: `units`, `raw`, `minDays`, `model`, `radius`, `threshold`,
`from`, `to`, `windUnit`, `param`, `by`, `season`, `year`, `start`, `end`,
`reference`, `type`, `comparedYears`. A location is `{ "lat", "lon" }` or
`{ "lat", "lng" }`.

### `responses`

The answers of the mocked transport, one per request, in order. A request
beyond the list is a test failure.

| Key | Meaning |
| --- | --- |
| `status` | HTTP status, default 200 |
| `headers` | Response headers |
| `fixture` | Name of a file in `fixtures/` to send as JSON |
| `body` | A JSON body |
| `text` | A raw body (not JSON) |
| `networkError` | `true`: the transport fails before a response arrives |

`fixture` and `body` imply `content-type: application/json`.

### `expect`

- `requests`: every request the call must send, in order. `origin` defaults to
  `https://api.kachelmannwetter.com`; `path` is percent-encoded; `query` must
  match exactly (brackets are part of the key, as in `threshold[temp]`);
  `headers` (lower-case names) must be present with these values;
  `absentHeaders` must not be sent.
- `golden: true`: the result must equal `results/<id>.json`.
- `result`: the expected result, inline. `null` means "no value".
- `error`: the call must fail.
  - `type` is one of `BadRequest` (400), `Authentication` (401),
    `PermissionDenied` (403), `NotFound` (404), `RateLimit` (429),
    `Server` (5xx), `Api` (other status), `Connection`, `InvalidResponse`,
    `MissingApiKey` and `InvalidArgument` (bad input, caught before a request).
  - `status`, `problem` (the parsed problem details) and `retryAfter`
    (an ISO timestamp) must match if given.
  - `messageContains` and `messageNotContains` check the error message.
- `rateLimit`: the rate-limit info the client holds after the call.

## Comparing results

The TypeScript SDK compares results exactly. Other SDKs compare loosely, since
their models differ:

- an expected `null` also matches a missing key;
- extra keys in the actual result are allowed;
- numbers are compared by value (`20` equals `20.0`).

Behaviour that depends on the clock or the environment (timeouts, cancellation,
the `KACHELMANN_API_KEY` fallback, backoff timing) is tested in each SDK's own
unit tests instead.

## Updating

The cases are hand-written. After changing a case or a fixture, regenerate the
golden results with the TypeScript SDK and review the diff:

```sh
cd typescript
UPDATE_CONFORMANCE=1 npx vitest run --project unit test/conformance.test.ts
git diff ../conformance/results
```

A change to a golden result changes the behaviour of every SDK, so each SDK has
to follow.
