"""HTTP transports. The clients only need ``send(request) -> response``."""

from __future__ import annotations

import time
import urllib.error
import urllib.request
from dataclasses import dataclass, field
from typing import TYPE_CHECKING, Any, Protocol, runtime_checkable

if TYPE_CHECKING:
    import ssl
    from collections.abc import Mapping
    from email.message import Message

__all__ = ["AsyncTransport", "HttpRequest", "HttpResponse", "Transport", "UrllibTransport"]


@dataclass(frozen=True)
class HttpRequest:
    """A request as handed to a transport."""

    method: str
    url: str
    headers: Mapping[str, str] = field(repr=False)
    """Request headers, including the credentials. Never log them."""
    timeout: float | None
    """Timeout for the whole request in seconds; ``None`` means no timeout."""


@dataclass(frozen=True)
class HttpResponse:
    """A response as returned by a transport."""

    status: int
    headers: Mapping[str, str]
    """Response headers with **lower-case** names."""
    body: bytes = field(repr=False)


@runtime_checkable
class Transport(Protocol):
    """Sends a request for :class:`kmw.Kachelmann`.

    Return any HTTP response (also 4xx/5xx) as :class:`HttpResponse`. Raise
    :class:`TimeoutError` if ``request.timeout`` expires; any other exception is
    reported as :class:`kmw.APIConnectionError`. Do not follow redirects.
    """

    def send(self, request: HttpRequest) -> HttpResponse: ...


@runtime_checkable
class AsyncTransport(Protocol):
    """Sends a request for :class:`kmw.AsyncKachelmann`. Same contract as :class:`Transport`."""

    async def send(self, request: HttpRequest) -> HttpResponse: ...


def lower_case_headers(items: Any) -> dict[str, str]:
    """Header pairs -> dict with lower-case names; repeated headers are joined with ``", "``."""
    headers: dict[str, str] = {}
    for name, value in items:
        key = str(name).lower()
        headers[key] = f"{headers[key]}, {value}" if key in headers else str(value)
    return headers


class _NoRedirect(urllib.request.HTTPRedirectHandler):
    """Redirects are not followed: a 3xx response becomes an error, and credentials stay put."""

    def redirect_request(
        self,
        req: urllib.request.Request,
        fp: Any,
        code: int,
        msg: str,
        headers: Message,
        newurl: str,
    ) -> urllib.request.Request | None:
        return None


_CHUNK = 64 * 1024


class UrllibTransport:
    """Default transport of :class:`kmw.Kachelmann`, built on :mod:`urllib.request`.

    Uses the proxy settings of the environment (``HTTPS_PROXY``, ...) unless
    ``proxies`` is given, and the system's certificate store unless
    ``ssl_context`` is given. Redirects are not followed.
    """

    def __init__(
        self,
        *,
        proxies: Mapping[str, str] | None = None,
        ssl_context: ssl.SSLContext | None = None,
    ) -> None:
        self._opener = urllib.request.build_opener(
            _NoRedirect(),
            urllib.request.ProxyHandler(dict(proxies) if proxies is not None else None),
            urllib.request.HTTPSHandler(context=ssl_context),
        )

    def send(self, request: HttpRequest) -> HttpResponse:
        timeout = request.timeout
        deadline = None if timeout is None else time.monotonic() + timeout
        req = urllib.request.Request(
            request.url, headers=dict(request.headers), method=request.method
        )
        try:
            response = self._opener.open(req, timeout=timeout)
        except urllib.error.HTTPError as error:
            # 4xx/5xx (and refused redirects) are responses, not failures.
            response = error
        except urllib.error.URLError as error:
            if isinstance(error.reason, TimeoutError):
                raise TimeoutError(str(error.reason)) from error
            raise
        with response:
            status = int(response.status if response.status is not None else response.getcode())
            headers = lower_case_headers(response.headers.items())
            chunks: list[bytes] = []
            while True:
                if deadline is not None and time.monotonic() > deadline:
                    raise TimeoutError("reading the response body timed out")
                try:
                    chunk = response.read(_CHUNK)
                except AttributeError:  # an HTTPError without a body
                    break
                if not chunk:
                    break
                chunks.append(chunk)
        return HttpResponse(status=status, headers=headers, body=b"".join(chunks))

    def close(self) -> None:
        """Nothing to release: urllib opens a new connection per request."""
