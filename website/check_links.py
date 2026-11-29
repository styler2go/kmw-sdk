#!/usr/bin/env python3
"""Check that every internal link and asset in the built site resolves. Standard library only.

    python3 website/check_links.py [SITE_DIR]

External URLs are not checked. Root-relative links must start with the site's base path (/kmw-sdk/).
Fragments (#anchor) must match an id or name attribute on the target page.
"""

from __future__ import annotations

import sys
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import unquote, urlsplit

BASE_PATH = "/kmw-sdk/"


class Collector(HTMLParser):
    def __init__(self) -> None:
        super().__init__()
        self.links: list[str] = []
        self.ids: set[str] = set()

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        for name, value in attrs:
            if value is None:
                continue
            if name in ("id", "name"):
                self.ids.add(value)
            elif (name == "href" and tag in ("a", "link")) or (name == "src" and tag in ("img", "script")):
                self.links.append(value)


def parse(path: Path) -> Collector:
    collector = Collector()
    collector.feed(path.read_text(encoding="utf-8", errors="replace"))
    return collector


def main() -> int:
    site = Path(sys.argv[1] if len(sys.argv) > 1 else Path(__file__).parent / "site").resolve()
    pages = {path: parse(path) for path in site.rglob("*.html")}
    problems: list[str] = []
    checked = 0
    for page, collector in pages.items():
        for link in collector.links:
            url = urlsplit(link)
            if url.scheme or url.netloc or link.startswith(("mailto:", "javascript:", "data:")):
                continue
            checked += 1
            if url.path.startswith("/"):
                if not url.path.startswith(BASE_PATH):
                    problems.append(f"{page.relative_to(site)}: {link} (outside {BASE_PATH})")
                    continue
                target = site / unquote(url.path[len(BASE_PATH) :])
            else:
                target = page.parent / unquote(url.path) if url.path else page
            target = target.resolve()
            if target.is_dir():
                target = target / "index.html"
            if not target.is_relative_to(site) or not target.exists():
                problems.append(f"{page.relative_to(site)}: {link} (missing)")
                continue
            if url.fragment and target.suffix == ".html":
                if unquote(url.fragment) not in pages[target].ids:
                    problems.append(f"{page.relative_to(site)}: {link} (missing anchor)")
    for problem in problems:
        print(problem)
    print(f"{len(pages)} pages, {checked} internal links checked, {len(problems)} broken")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
