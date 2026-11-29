#!/usr/bin/env python3
"""Build the documentation site into website/site/.

The guides in website/docs/ are hand-written. The API reference is generated as Markdown and rendered
by MkDocs in the same site:

- TypeScript: TypeDoc with typedoc-plugin-markdown  -> docs/api/typescript/ (git-ignored)
- Go: gomarkdoc                                     -> docs/api/go/ (git-ignored)
- PHP: website/phpdoc_md.php (Reflection)           -> docs/api/php/ (git-ignored)
- Python: mkdocstrings, while MkDocs builds (docs/api/python/ is committed)

Afterwards it runs `mkdocs build --strict` and checks the internal links of the built site.
Needs uv, Node.js/npm, Go and PHP on PATH. Uses the Python standard library only.

    python3 website/build.py            # full build
    python3 website/build.py --no-api   # skip TypeDoc, gomarkdoc and PHP; links into them only warn
    python3 website/build.py --serve    # build, then serve with live reload on http://127.0.0.1:8000/kmw-sdk/
"""

from __future__ import annotations

import argparse
import os
import shutil
import subprocess
import sys
import time
from pathlib import Path

WEBSITE = Path(__file__).resolve().parent
ROOT = WEBSITE.parent
DOCS = WEBSITE / "docs"
SITE = WEBSITE / "site"
API = DOCS / "api"

GOMARKDOC = "github.com/princjef/gomarkdoc/cmd/gomarkdoc@v1.1.0"
REPO_URL = "https://github.com/styler2go/kmw-sdk"

TYPESCRIPT_NAV = """\
nav:
  - index.md
  - Classes: classes
  - Interfaces: interfaces
  - Type aliases: type-aliases
  - Functions: functions
  - Variables: variables
"""


def log(message: str) -> None:
    print(f"==> {message}", flush=True)


def run(cmd: list[str], cwd: Path = ROOT, env: dict[str, str] | None = None) -> None:
    print("    $ " + " ".join(cmd), flush=True)
    subprocess.run(cmd, cwd=cwd, check=True, env={**os.environ, **(env or {})})


def typescript() -> None:
    log("TypeScript API reference (TypeDoc + typedoc-plugin-markdown)")
    if not (WEBSITE / "node_modules").is_dir():
        run(["npm", "ci", "--ignore-scripts", "--no-audit", "--no-fund"], cwd=WEBSITE)
    run(["npx", "--no-install", "typedoc", "--options", "typedoc.json", "--logLevel", "Warn"], cwd=WEBSITE)
    (API / "typescript/.nav.yml").write_text(TYPESCRIPT_NAV, encoding="utf-8")


def go() -> None:
    log("Go API reference (gomarkdoc)")
    out = API / "go/index.md"
    out.parent.mkdir(parents=True, exist_ok=True)
    run(
        [
            "go", "run", GOMARKDOC,
            "--repository.url", REPO_URL,
            "--repository.default-branch", "main",
            "--repository.path", "/go/",
            "--output", str(out), ".",
        ],
        cwd=ROOT / "go",
    )  # fmt: skip
    text = out.read_text(encoding="utf-8")
    # gomarkdoc escapes for GitHub; in link texts `\\\*T` would show up as `\*T` in Python-Markdown.
    text = text.replace("[\\\\\\*", "[\\*")
    text = text.replace("\n# kmw\n", "\n# Go API reference\n\nPackage `kmw`, also on [pkg.go.dev](https://pkg.go.dev/github.com/styler2go/kmw-sdk/go).\n", 1)
    out.write_text(text, encoding="utf-8")


def php() -> None:
    log("PHP API reference (website/phpdoc_md.php)")
    run(["php", str(WEBSITE / "phpdoc_md.php"), str(ROOT / "php/src"), str(API / "php")])


def placeholders() -> None:
    """With --no-api: stub pages for API references that were never generated, so the nav resolves."""
    for name in ("typescript", "go", "php"):
        index = API / name / "index.md"
        if not index.exists():
            index.parent.mkdir(parents=True, exist_ok=True)
            index.write_text(
                f"# {name}\n\nNot generated: run `python3 website/build.py` without `--no-api`.\n", encoding="utf-8"
            )


def mkdocs(serve: bool, strict: bool) -> None:
    log("Site (Material for MkDocs)")
    cmd = ["uv", "run", "--no-project", "--quiet", "--with-requirements", "requirements.txt", "mkdocs"]
    cmd += ["serve", "--livereload"] if serve else ["build"]
    cmd += ["--strict"] if strict else ["--no-strict"]
    run(cmd, cwd=WEBSITE, env={"NO_MKDOCS_2_WARNING": "1"})


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--no-api", action="store_true", help="skip generating the TypeScript, Go and PHP reference")
    parser.add_argument("--serve", action="store_true", help="run `mkdocs serve` instead of `mkdocs build`")
    args = parser.parse_args()

    started = time.monotonic()
    if args.no_api:
        placeholders()
    else:
        for name in ("typescript", "go", "php"):
            shutil.rmtree(API / name, ignore_errors=True)
        typescript()
        go()
        php()
    # Without the generated references, guide links into them cannot resolve: warn instead of failing.
    mkdocs(args.serve, strict=not args.no_api)
    if not args.serve and not args.no_api:
        log("Link check")
        run([sys.executable, str(WEBSITE / "check_links.py"), str(SITE)])
    if not args.serve:
        log(f"Done in {time.monotonic() - started:.1f} s: {SITE.relative_to(ROOT)}/index.html")


if __name__ == "__main__":
    try:
        main()
    except subprocess.CalledProcessError as error:
        sys.exit(error.returncode)
