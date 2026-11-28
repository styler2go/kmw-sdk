# Contributing

Thanks for helping! Issues and pull requests are welcome at
<https://github.com/styler2go/kmw-sdk>.

The repository holds one SDK per language (`typescript/`, …) plus shared files:
the OpenAPI spec in `docs/api/_doc.json` and the synthetic fixtures and test cases in `conformance/`.
A behaviour change belongs in every SDK and in `conformance/`.

## TypeScript

Run these in `typescript/`:

```sh
npm ci
npm run typecheck   # tsc, including the spec drift check
npm run lint        # Biome (npm run format fixes most issues)
npm test            # unit tests, no network, no API key
npm run build       # ESM + CJS + .d.ts via tsdown
npm run check:package  # publint + are-the-types-wrong
npm run test:smoke  # node:test against the built bundles (works on Node.js 20)
```

The published package supports Node.js 20+. Development needs Node.js 22.18+ because the tooling (vitest, tsdown, changesets) requires it and the scripts in `scripts/` run TypeScript directly. CI checks Node.js 20, 22 and 24 with `test:smoke`.

## Ground rules

- **Never commit an API key**, not in code, tests, fixtures, logs or issue reports. Tests use the dummy key `test-key-not-real`.
- **Fixtures are synthetic** and live in `conformance/fixtures/`, shared by all SDKs. Use made-up stations ("Example Station Alpha"), people and places, coordinates at sea (`12.5, -30.25`) and dates in 2030. Do not commit real API responses.
- The OpenAPI spec in `docs/api/_doc.json` is the source of truth for paths, parameters, fields and units. Name the unit of every numeric field in its JSDoc.
- Code and docs are in English.
- TypeScript: add a changeset (`npm run changeset` in `typescript/`) for every user-facing change.

## Keeping up with the API spec

```sh
cd typescript
npm run spec:update   # downloads https://api.kachelmannwetter.com/v02/_doc.json, regenerates src/generated/openapi.ts
npm run typecheck
```

`spec:update` prints added and removed paths and schemas. `typescript/test/types/spec-drift.ts` compares the keys of every
public response type with the generated schema, in both directions. A changed schema therefore fails
`npm run typecheck` with a message that names the differing keys. Update the types in `typescript/src/types/` (and their
JSDoc units) until it passes.

## Live tests (opt-in)

```sh
cd typescript
KACHELMANN_API_KEY=your-key npm run test:live
```

They run against the real API (about 15 requests; mind your plan's daily limit) and are skipped unless both
`KACHELMANN_LIVE_TEST=1` (set by the script) and `KACHELMANN_API_KEY` are present. They also print whether
`weatherSymbol` still works without a key and whether `client.experimental.climate` accepts your key. CI never runs them.

## Checking the normalizers against real responses

```sh
cd typescript
KACHELMANN_API_KEY=your-key npm run capture-fixtures
npm test
```

`capture-fixtures` stores responses of the documented endpoints in `conformance/fixtures/captured/`. That directory is
git-ignored. Before writing, the script replaces coordinates with synthetic ones and station names with placeholders.
It aborts if the key appears in a response. `typescript/test/captured.test.ts` then runs the normalizers over these files.
Optional variables: `KACHELMANN_CAPTURE_LAT`, `KACHELMANN_CAPTURE_LON`, `KACHELMANN_CAPTURE_STATION`.
Check the files before sharing anything from them. Climate and photo responses are never captured because they contain personal data.

## Releases

### npm (TypeScript)

Releases use [Changesets](https://github.com/changesets/changesets) and npm trusted publishing:

1. PRs add changesets (`npm run changeset`).
2. On `main`, the release workflow opens a "Version Packages" PR that bumps the version and updates `typescript/CHANGELOG.md`.
3. Merging that PR publishes to npm from GitHub Actions with provenance. No npm token is stored.

One-time setup by the maintainer:

1. Make sure the npm scope `@kmw` belongs to you: `npm org ls kmw`. If it doesn't, rename the package as described in `docs/IDENTITY.md`.
2. Publish `0.1.0` once manually (`npm publish --access public`), or create the package on npmjs.com.
3. On npmjs.com, open the package settings, find "Trusted publishing" and add GitHub Actions: repository `styler2go/kmw-sdk`, workflow `release.yml`, environment `npm`.
4. On GitHub, create the environment `npm` and allow GitHub Actions to create pull requests (Settings → Actions → General).
