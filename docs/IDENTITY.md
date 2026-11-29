# Project identity

All names that identify the package, its owner and its home are listed here.
To rename the package or move the repository, change the values below and
replace them in every file listed under "Used in".

| Key             | Value                                                  |
| --------------- | ------------------------------------------------------ |
| npm package     | `kmw-sdk` (unscoped; the scope `@kmw` belongs to someone else) |
| Go module       | `github.com/styler2go/kmw-sdk/go` (follows the repo)   |
| Composer package| `kmw/sdk` (Packagist vendor `kmw` must be verified)    |
| PyPI package    | `kmw-sdk` (import name `kmw`)                          |
| PHP mirror repo | `styler2go/kmw-sdk-php` (read-only split of `php/`)    |
| Author / ©      | `styler2go`                                            |
| GitHub owner    | `styler2go`                                            |
| GitHub repo     | `kmw-sdk` → `https://github.com/styler2go/kmw-sdk`     |
| Git commit user | `styler2go <styler2go@users.noreply.github.com>`       |
| Security contact| GitHub private vulnerability reporting on the repo     |

## Used in

- `typescript/package.json`: `name`, `author`, `homepage`, `bugs`, `repository`
- `go/go.mod`: module path; its imports in `go/*_test.go` and `go/README.md`
- `php/composer.json`: `name`, `authors`, `homepage`, `support`
- `python/pyproject.toml`: `name`, `authors`, `project.urls`
- `LICENSE`, `typescript/LICENSE`, `go/LICENSE`, `php/LICENSE`, `python/LICENSE`: copyright line
- `README.md`, `typescript/README.md`, `go/README.md`, `php/README.md`, `python/README.md`: title, install command, badges, import examples
- `CONTRIBUTING.md`, `SECURITY.md`: repository links
- `typescript/.changeset/config.json`: `changelog` repo (`styler2go/kmw-sdk`)
- `.github/workflows/release.yml`, `.github/workflows/python-release.yml`: `if: github.repository == 'styler2go/kmw-sdk'`
- `typescript/CHANGELOG.md`, `typescript/.changeset/initial-release.md`: package name

The npm package name is not used at runtime, so `typescript/src/` needs no change. The Go module path is: moving the repository changes the import path for Go users.

Quick check for leftovers after a rename:

```sh
git grep -nE "kmw/sdk|styler2go|kmw-sdk"
```
