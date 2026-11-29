"""Recording fake transports for the tests. No network access."""

from __future__ import annotations

import json
from collections.abc import Mapping, Sequence
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

from kmw import HttpRequest, HttpResponse

TEST_KEY = "test-key-not-real"
CONFORMANCE = Path(__file__).resolve().parents[2] / "conformance"


def response_from_spec(spec: Mapping[str, Any]) -> HttpResponse:
    """A conformance ``responses`` entry -> :class:`HttpResponse`."""
    headers = {str(k).lower(): str(v) for k, v in spec.get("headers", {}).items()}
    body = b""
    if "fixture" in spec:
        body = (CONFORMANCE / "fixtures" / f"{spec['fixture']}.json").read_bytes()
        headers.setdefault("content-type", "application/json")
    elif "body" in spec:
        body = json.dumps(spec["body"]).encode()
        headers.setdefault("content-type", "application/json")
    elif "text" in spec:
        body = str(spec["text"]).encode()
    return HttpResponse(status=int(spec.get("status", 200)), headers=headers, body=body)


@dataclass
class _Recorder:
    """Answers with the given responses in order and records every request."""

    responses: Sequence[Mapping[str, Any]] = ()
    requests: list[HttpRequest] = field(default_factory=list)
    overflow: bool = False

    def _next(self, request: HttpRequest) -> HttpResponse:
        self.requests.append(request)
        index = len(self.requests) - 1
        if index >= len(self.responses):
            self.overflow = True
            raise AssertionError(f"unexpected request #{index + 1}: {request.url}")
        spec = self.responses[index]
        if spec.get("networkError"):
            raise OSError("connection refused")
        return response_from_spec(spec)


@dataclass
class FakeTransport(_Recorder):
    """A sync transport that answers with the given responses in order."""

    def send(self, request: HttpRequest) -> HttpResponse:
        return self._next(request)


@dataclass
class AsyncFakeTransport(_Recorder):
    """An async transport that answers with the given responses in order."""

    async def send(self, request: HttpRequest) -> HttpResponse:
        return self._next(request)


def json_response(
    body: Any, status: int = 200, headers: Mapping[str, str] | None = None
) -> dict[str, Any]:
    """A ``responses`` entry with a JSON body."""
    return {"status": status, "body": body, "headers": dict(headers or {})}
