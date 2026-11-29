"""MkDocs hooks for the documentation site.

The Python SDK writes its docstrings in reST/Sphinx style. mkdocstrings renders them as Markdown, which
leaves two reST constructs behind; this hook fixes them in the rendered HTML:

- roles such as ``:class:`Kachelmann` ``: the backticks become code, the role prefix (and a leading
  ``~``) is removed;
- simple tables (rows framed by ``==== ====`` border lines) end up as one paragraph; they are turned
  into HTML tables.
"""

from __future__ import annotations

import html
import re
from typing import Any

_ROLE = re.compile(r":(?:py:)?(?:class|func|meth|attr|data|mod|exc|obj|const):(<code>)~?")
_BORDER = r"=+(?: +=+)+"
_SIMPLE_TABLE = re.compile(rf"<p>({_BORDER})\n(.*?)\n\1\n(.*?)\n\1</p>", re.DOTALL)


def _to_source(fragment: str) -> str:
    """Reverts the inline Markdown rendering so that column positions match the docstring again."""
    fragment = re.sub(r"</?code>", "``", fragment)
    fragment = re.sub(r"</?strong>", "**", fragment)
    return html.unescape(fragment)


def _to_html(cell: str) -> str:
    cell = html.escape(cell.strip(), quote=False)
    cell = re.sub(r"``(.+?)``", r"<code>\1</code>", cell)
    return re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", cell)


def _split(row: str, starts: list[int]) -> list[str]:
    bounds = [*starts[1:], None]
    return [_to_html(row[start:end]) for start, end in zip(starts, bounds)]


def _table(match: re.Match[str]) -> str:
    starts = [m.start() for m in re.finditer(r"=+", match.group(1))]
    header = _split(_to_source(match.group(2)), starts)
    rows = [_split(_to_source(line), starts) for line in match.group(3).splitlines()]
    head = "".join(f"<th>{cell}</th>" for cell in header)
    body = "".join("<tr>" + "".join(f"<td>{cell}</td>" for cell in row) + "</tr>" for row in rows)
    return f"<table><thead><tr>{head}</tr></thead><tbody>{body}</tbody></table>"


def on_page_content(content: str, **_: Any) -> str:
    return _SIMPLE_TABLE.sub(_table, _ROLE.sub(r"\1", content))
