# Contributing

Thanks for helping! Issues and pull requests are welcome at
<https://github.com/styler2go/kmw-sdk>.

The repository holds one SDK per language (`typescript/`, `go/`, `php/`, `python/`) plus shared files:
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

## Go

Run these in `go/` (Go 1.25+; CI checks `oldstable` and `stable`):

```sh
gofmt -l .           # must print nothing
go vet ./...
go test -race ./...  # unit tests and the conformance suite, no network, no API key
KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=your-key go test -run Live ./...  # opt-in live tests
```

The module uses only the standard library. Keep it that way.

## PHP

Run these in `php/` (PHP 8.3+ with `ext-curl`; CI checks 8.3, 8.4 and 8.5):

```sh
composer install
composer validate --strict
composer lint      # php -l on every file
composer analyse   # PHPStan, level max, no baseline
composer cs        # PHP-CS-Fixer, PER-CS (composer cs:fix fixes it)
composer test      # unit tests and the conformance suite, no network, no API key
KACHELMANN_API_KEY=your-key composer test:live  # opt-in live tests
```

The package needs only `ext-curl` and `ext-json` at runtime. The PSR interfaces are dev dependencies; keep it that way.
Do not commit `composer.lock`.

## Python

Run these in `python/` with [uv](https://docs.astral.sh/uv/) (Python 3.10+; CI checks 3.10 to 3.14):

```sh
uv sync
uv run ruff check
uv run ruff format --check   # uv run ruff format fixes it
uv run mypy                  # strict, over src, tests and scripts
uv run pytest                # unit tests and the conformance suite, no network, no API key
KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=your-key uv run pytest tests/test_live.py  # opt-in live tests
```

The synchronous client uses only the standard library; `httpx` is an optional dependency for the async client
(`kmw-sdk[async]`). Keep it that way. `src/kmw/_async_resources.py` mirrors `src/kmw/_resources.py`; change both.

## Conformance suite

`conformance/cases/*.json` describe requests, normalized results and errors in a language-neutral way;
see [conformance/README.md](conformance/README.md). Every SDK runs them in its unit tests. After changing a case or a
fixture, regenerate the golden results with `UPDATE_CONFORMANCE=1 npx vitest run --project unit test/conformance.test.ts`
in `typescript/` and review the diff.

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

## Documentation site

The site at <https://styler2go.github.io/kmw-sdk/> is built with [Material for MkDocs](https://squidfunk.github.io/mkdocs-material/)
from `website/`. The workflow `.github/workflows/pages.yml` rebuilds and deploys it on every push to `main` that touches the
site, a README or the source of an SDK.

- **Guides** (`website/docs/*.md`) are written by hand, one page per topic, with one content tab per language
  (TypeScript, Python, Go, PHP, in this order). When you add or change a feature, update the guide page and its examples
  in all four tabs.
- **API references** are generated on every build and are git-ignored: TypeScript with TypeDoc and
  typedoc-plugin-markdown (`website/typedoc.json`), Python with mkdocstrings (pages in `website/docs/api/python/`), Go with
  gomarkdoc, PHP with the Reflection script `website/phpdoc_md.php`. Doc comments in the SDKs are therefore part of the site.

Build locally (needs Python 3.10+, [uv](https://docs.astral.sh/uv/), Node.js 22+, Go and PHP 8.3+):

```sh
python3 website/build.py           # API references, mkdocs build --strict, link check -> website/site/
python3 website/build.py --serve   # API references, then mkdocs serve (live reload) on http://127.0.0.1:8000/kmw-sdk/
python3 website/build.py --no-api  # skip TypeDoc, gomarkdoc and PHP; needs only Python and uv
```

The tool versions are pinned: Python packages in `website/requirements.txt` (with hashes, compiled from
`website/requirements.in` by `uv pip compile`), TypeDoc in `website/package-lock.json`, gomarkdoc in `website/build.py`.
The build fails on any MkDocs warning, broken internal link or missing anchor.

## Versioning

All SDKs share major.minor; the patch version is per SDK.

- **A new feature** (endpoint, option, method such as `location()`) goes into every SDK and into `conformance/`, and every
  SDK gets the same new minor version (0.2.x → 0.3.0). Release them together.
- **A fix for one language** raises only that SDK's patch version (TypeScript 0.2.0 → 0.2.1, the others stay). Patch
  versions may differ between the SDKs.
- A breaking change raises the minor version while the SDKs are on `0.x`, and the major version from `1.0` on, in every SDK.

`python3 scripts/check_versions.py` compares major.minor of the TypeScript version (including pending changesets), the
Python `_version.py` and the newest released headings in `go/CHANGELOG.md` and `php/CHANGELOG.md`. CI runs it on every
change to these files.

## Releases

### npm (TypeScript)

Releases use [Changesets](https://github.com/changesets/changesets) and npm trusted publishing:

1. PRs add changesets (`npm run changeset`).
2. On `main`, the release workflow opens a "Version Packages" PR that bumps the version and updates `typescript/CHANGELOG.md`.
3. Merging that PR publishes to npm from GitHub Actions with provenance. No npm token is stored.

One-time setup by the maintainer:

1. Log in to npm with the account that owns `kmw-sdk` (`npm login`).
2. Publish `0.1.0` once manually: `npm publish --access public --provenance=false` (provenance only works from GitHub Actions).
3. On npmjs.com, open the package settings, find "Trusted publishing" and add GitHub Actions: repository `styler2go/kmw-sdk`, workflow `release.yml`, environment `npm`, and tick "Direct publishing". Without it npm only allows staged publishes and the workflow fails with `E403 OIDC permission denied for this action`.
4. On GitHub, create the environment `npm` and allow GitHub Actions to create pull requests (Settings → Actions → General).
5. Protect the environment `npm`: required reviewer (the maintainer) and deployment branch `main` only. Every
   publish then waits for an explicit approval in the Actions run.

### Go module

The module path is `github.com/styler2go/kmw-sdk/go`. A module in a subdirectory is versioned with prefixed tags:

1. Run `gofmt -l .`, `go vet ./...` and `go test -race ./...` in `go/`.
2. Tag the release commit on `main`: `git tag go/v0.1.0 && git push origin go/v0.1.0`.
3. Users install it with `go get github.com/styler2go/kmw-sdk/go@v0.1.0`. To list the version on pkg.go.dev right away, run
   `GOPROXY=proxy.golang.org go list -m github.com/styler2go/kmw-sdk/go@v0.1.0` once.

Stay on `v0.x` while the API may change. A `v2` or later requires the module path `github.com/styler2go/kmw-sdk/go/v2`.

### Composer package (PHP)

Packagist needs `composer.json` at the repository root, so `php/` is published through a read-only mirror,
`styler2go/kmw-sdk-php`.

1. In `php/`, run `composer validate --strict`, `composer lint`, `composer analyse`, `composer cs` and `composer test`.
2. Tag the release commit on `main`: `git tag php/v0.1.0`.
3. Split `php/` into the mirror and tag it there:
   ```sh
   git subtree split --prefix=php -b php-split
   git push git@github.com:styler2go/kmw-sdk-php.git php-split:main
   ```
   Then tag `v0.1.0` on the mirror.
4. One-time setup: create the mirror repository, submit it on packagist.org as `kmw/sdk` (check first that the vendor
   name `kmw` is free or yours) and enable the GitHub hook, so new mirror tags appear automatically.

Stay on `v0.x` while the API may change. Never commit to the mirror directly.

### Python package

The Python package lives in `python/` and is published to PyPI as `kmw-sdk` (import name `kmw`).

1. Update `python/src/kmw/_version.py` and move the "Unreleased" entries in `python/CHANGELOG.md` under the new version.
2. Merge to `main`, then tag that commit `python/vX.Y.Z` (the tag must match the package version) and push the tag.
3. `.github/workflows/python-release.yml` tests and builds the sdist and wheel, then publishes them to PyPI via
   Trusted Publishing (OIDC) with attestations. No PyPI token is stored.

One-time setup: on PyPI, add a pending Trusted Publisher for the project `kmw-sdk` (owner `styler2go`, repository
`kmw-sdk`, workflow `python-release.yml`, environment `pypi`). On GitHub, create the environment `pypi` with the
maintainer as required reviewer, so every release waits for approval.

Releases of all packages happen only after the maintainer explicitly approves them.
