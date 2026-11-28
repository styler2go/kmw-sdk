# Project identity

All names that identify the package, its owner and its home are listed here.
To rename the package or move the repository, change the values below and
replace them in every file listed under "Used in".

| Key             | Value                                                  |
| --------------- | ------------------------------------------------------ |
| npm package     | `@kmw/sdk`                                             |
| npm scope       | `kmw` (ownership must be verified: `npm org ls kmw`)   |
| Author / ©      | `styler2go`                                            |
| GitHub owner    | `styler2go`                                            |
| GitHub repo     | `kmw-sdk` → `https://github.com/styler2go/kmw-sdk`     |
| Git commit user | `styler2go <styler2go@users.noreply.github.com>`       |
| Security contact| GitHub private vulnerability reporting on the repo     |

## Used in

- `package.json`: `name`, `author`, `homepage`, `bugs`, `repository`
- `LICENSE`: copyright line
- `README.md`: title, install command, badges, import examples
- `CONTRIBUTING.md`, `SECURITY.md`: repository links
- `.changeset/config.json`: `changelog` repo (`styler2go/kmw-sdk`)
- `.github/workflows/release.yml`: `if: github.repository == 'styler2go/kmw-sdk'`
- `CHANGELOG.md`, `.changeset/initial-release.md`: package name

The package name is not used at runtime, so `src/` needs no change.

Quick check for leftovers after a rename:

```sh
git grep -nE "@kmw/sdk|styler2go|kmw-sdk"
```
