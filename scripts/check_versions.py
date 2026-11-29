#!/usr/bin/env python3
"""Checks that every SDK has the same major.minor version.

All SDKs share major.minor: X.Y means the same features in every language. The
patch version is per SDK. See "Versioning" in CONTRIBUTING.md.

Where the version of each SDK comes from:

- TypeScript: typescript/package.json, plus the bump of pending changesets in
  typescript/.changeset/ (they become the next version on release)
- Python: python/src/kmw/_version.py
- Go and PHP: the newest released heading ("## X.Y.Z - date") in their CHANGELOG.md

Standard library only; run it from anywhere: python3 scripts/check_versions.py
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
VERSION = re.compile(r"(\d+)\.(\d+)\.(\d+)")
BUMPS = {"patch": 0, "minor": 1, "major": 2}


def parse(text: str, source: str) -> tuple[int, int, int]:
    match = VERSION.fullmatch(text.strip())
    if not match:
        sys.exit(f"{source}: '{text}' is not a version X.Y.Z")
    major, minor, patch = (int(part) for part in match.groups())
    return major, minor, patch


def typescript() -> tuple[tuple[int, int, int], str]:
    package = json.loads((ROOT / "typescript/package.json").read_text())
    name = package["name"]
    version = parse(package["version"], "typescript/package.json")
    bump = -1
    for changeset in sorted((ROOT / "typescript/.changeset").glob("*.md")):
        if changeset.name == "README.md":
            continue
        front = changeset.read_text().split("---")[1]
        for line in front.splitlines():
            match = re.fullmatch(r"\s*['\"]?([^'\":]+)['\"]?\s*:\s*(major|minor|patch)\s*", line)
            if match and match.group(1) == name:
                bump = max(bump, BUMPS[match.group(2)])
    major, minor, patch = version
    if bump == -1:
        return version, "package.json"
    # Changesets bumps 0.x versions like 1.x: a minor goes 0.1.1 -> 0.2.0.
    if bump == 2:
        return (major + 1, 0, 0), "package.json + pending major changeset"
    if bump == 1:
        return (major, minor + 1, 0), "package.json + pending minor changeset"
    return (major, minor, patch + 1), "package.json + pending patch changeset"


def python() -> tuple[tuple[int, int, int], str]:
    text = (ROOT / "python/src/kmw/_version.py").read_text()
    match = re.search(r"__version__\s*=\s*['\"]([^'\"]+)['\"]", text)
    if not match:
        sys.exit("python/src/kmw/_version.py: no __version__")
    return parse(match.group(1), "python/src/kmw/_version.py"), "_version.py"


def changelog(path: str) -> tuple[tuple[int, int, int], str]:
    for line in (ROOT / path).read_text().splitlines():
        match = re.match(r"##\s+(\d+\.\d+\.\d+)\b", line)
        if match:
            return parse(match.group(1), path), "CHANGELOG.md"
    sys.exit(f"{path}: no released version heading (## X.Y.Z - date)")


def main() -> int:
    versions = {
        "TypeScript": typescript(),
        "Python": python(),
        "Go": changelog("go/CHANGELOG.md"),
        "PHP": changelog("php/CHANGELOG.md"),
    }
    for sdk, (version, source) in versions.items():
        print(f"{sdk:<11} {'.'.join(map(str, version)):<8} ({source})")
    minors = {version[:2] for version, _ in versions.values()}
    if len(minors) > 1:
        print(
            "\nThe SDKs differ in major.minor. A new feature ships in every SDK with the same"
            "\nminor version; only the patch version may differ. See 'Versioning' in CONTRIBUTING.md.",
            file=sys.stderr,
        )
        return 1
    print("\nAll SDKs share major.minor.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
