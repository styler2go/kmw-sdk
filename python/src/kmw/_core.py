"""Transport-independent request handling, shared by the sync and the async client."""

from __future__ import annotations

import asyncio
import json
import math
import random
import re
import time
from collections.abc import Callable, Mapping
from dataclasses import dataclass
from datetime import datetime, timezone
from typing import TYPE_CHECKING, Any, Generic, Literal, TypeVar
from urllib.parse import urlsplit

from ._rate_limit import RateLimitInfo, parse_rate_limit
from ._validate import QueryValue, build_query, is_number
from ._version import __version__
from .errors import (
    APIConnectionError,
    APITimeoutError,
    InvalidArgumentError,
    InvalidResponseError,
    KachelmannError,
    MissingAPIKeyError,
    RateLimitError,
    ServerError,
    create_api_error,
)

if TYPE_CHECKING:
    from ._auth import Credentials
    from ._http import AsyncTransport, HttpResponse, Transport
    from .types import UnitSystem

from ._http import HttpRequest

T = TypeVar("T")

DEFAULT_BASE_URL = "https://api.kachelmannwetter.com/v02"
"""Default API base URL."""
DEFAULT_TIMEOUT = 10.0
"""Default per-attempt timeout in seconds."""
USER_AGENT = f"kmw-sdk-python/{__version__}"

AuthMode = Literal["required", "optional", "none"]
"""``required``: fail before sending without credentials; ``optional``: send them
if configured; ``none``: never send them (public endpoints)."""


@dataclass(frozen=True)
class RetryOptions:
    """Retries for transient failures: connection errors, timeouts, HTTP 429 and 5xx.

    Retries are **disabled by default**, because plans have a daily request limit.
    """

    retries: int = 0
    """Number of retries after the first attempt."""
    min_delay: float = 0.5
    """Base delay for the exponential backoff, in seconds."""
    max_delay: float = 10.0
    """Upper bound for a single delay, in seconds. A 429 response whose
    ``x-ratelimit-retry-after`` lies further in the future is not retried."""

    def __post_init__(self) -> None:
        if not isinstance(self.retries, int) or isinstance(self.retries, bool) or self.retries < 0:
            raise InvalidArgumentError("retry.retries must be a non-negative integer")
        for name in ("min_delay", "max_delay"):
            value = getattr(self, name)
            if not is_number(value) or not math.isfinite(value) or value < 0:
                raise InvalidArgumentError(f"retry.{name} must be a non-negative number")


@dataclass(frozen=True)
class Request:
    """An API request, before the client adds its configuration."""

    path: str
    query: Mapping[str, QueryValue] | None = None
    auth: AuthMode = "required"
    accept: str = "application/json"
    text: bool = False
    """Return the body as text instead of parsing JSON."""


@dataclass(frozen=True)
class Call(Generic[T]):
    """A request plus the function that normalizes its response."""

    request: Request
    parse: Callable[[Any], T]


_TOKEN = re.compile(r"[!#$%&'*+.^_`|~0-9A-Za-z-]+")
_RESERVED_HEADERS = {"x-api-key", "authorization", "accept"}
_RETRYABLE_STATUS = {500, 502, 503, 504}


def resolve_timeout(value: object, name: str = "timeout") -> float | None:
    """Seconds -> per-attempt timeout; ``0`` means none."""
    if not is_number(value) or not (math.isfinite(value) or value == math.inf) or value < 0:
        raise InvalidArgumentError(f"{name} must be a non-negative number of seconds")
    return None if value in (0, math.inf) else float(value)


def resolve_retry(retry: object) -> RetryOptions:
    if isinstance(retry, RetryOptions):
        return retry
    if isinstance(retry, int) and not isinstance(retry, bool):
        return RetryOptions(retries=retry)
    raise InvalidArgumentError("retry must be a number of retries or RetryOptions")


def resolve_units(value: object) -> UnitSystem:
    if value == "metric":
        return "metric"
    if value == "imperial":
        return "imperial"
    raise InvalidArgumentError(f'units must be "metric" or "imperial", got {value!r}')


def resolve_base_url(value: object) -> str:
    if not isinstance(value, str):
        raise InvalidArgumentError("base_url must be a string")
    url = value.strip().rstrip("/")
    parts = urlsplit(url)
    if parts.scheme not in ("http", "https") or not parts.netloc:
        raise InvalidArgumentError("base_url must be an absolute http or https URL")
    return url


def resolve_headers(headers: object) -> tuple[tuple[str, str], ...]:
    if headers is None:
        return ()
    if not isinstance(headers, Mapping):
        raise InvalidArgumentError("headers must be a mapping of header names to values")
    result: list[tuple[str, str]] = []
    for name, value in headers.items():
        if not isinstance(name, str) or _TOKEN.fullmatch(name) is None:
            raise InvalidArgumentError(f"Invalid header name: {name!r}")
        if not isinstance(value, str) or "\r" in value or "\n" in value:
            raise InvalidArgumentError(f"Invalid value for header {name}")
        # Credentials and Accept are only ever set by the SDK.
        if name.lower() not in _RESERVED_HEADERS:
            result.append((name, value))
    return tuple(result)


def retry_delay(
    error: BaseException,
    attempt: int,
    retry: RetryOptions,
    *,
    now: datetime | None = None,
    rand: Callable[[], float] = random.random,
) -> float | None:
    """Seconds to wait before the next attempt, or ``None`` if ``error`` must not be retried."""
    exponential = retry.min_delay * 2.0 ** min(attempt, 64)
    backoff = min(retry.max_delay, exponential) * (0.5 + rand() * 0.5)
    if isinstance(error, RateLimitError):
        retry_after = error.retry_after
        if retry_after is None:
            return backoff
        wait = (retry_after - (now or datetime.now(timezone.utc))).total_seconds()
        return max(0.0, wait) if wait <= retry.max_delay else None
    if isinstance(error, ServerError):
        return backoff if error.status in _RETRYABLE_STATUS else None
    if isinstance(error, (APIConnectionError, APITimeoutError)):
        return backoff
    return None


def _reject_constant(name: str) -> Any:
    raise ValueError(f"{name} is not valid JSON")


def _decode(body: bytes) -> str:
    return body.decode("utf-8-sig", errors="replace")


def _error_body(body: bytes) -> Any:
    text = _decode(body)
    if text == "":
        return None
    try:
        return json.loads(text, parse_constant=_reject_constant)
    except ValueError:
        return f"{text[:2000]}…" if len(text) > 2000 else text


class Core:
    """Configuration, request building, response handling and the retry loops."""

    def __init__(
        self,
        *,
        credentials: Credentials | None,
        base_url: str,
        timeout: float | None,
        retry: RetryOptions,
        headers: tuple[tuple[str, str], ...],
        units: UnitSystem,
    ) -> None:
        self.credentials = credentials
        self.base_url = base_url
        self.timeout = timeout
        self.retry = retry
        self.headers = headers
        self.units = units
        self.rate_limit: RateLimitInfo | None = None

    def url(self, path: str, query: Mapping[str, QueryValue] | None = None) -> str:
        """Absolute URL for a path, without credentials."""
        return f"{self.base_url}{path}{build_query(query)}"

    def units_for(self, units: object) -> UnitSystem:
        """Per-call units: ``None`` uses the client default."""
        return self.units if units is None else resolve_units(units)

    def call_timeout(self, timeout: object) -> float | None:
        """Per-call timeout: ``None`` uses the client default, ``0`` disables it."""
        return self.timeout if timeout is None else resolve_timeout(timeout)

    def prepare(self, request: Request, timeout: float | None) -> HttpRequest:
        headers = dict(self.headers)
        if not any(name.lower() == "user-agent" for name in headers):
            headers["User-Agent"] = USER_AGENT
        headers["Accept"] = request.accept
        if request.auth == "required" and self.credentials is None:
            raise MissingAPIKeyError
        if request.auth != "none" and self.credentials is not None:
            headers[self.credentials.header] = self.credentials.value
        return HttpRequest("GET", self.url(request.path, request.query), headers, timeout)

    def handle(self, request: Request, url: str, response: HttpResponse) -> Any:
        rate_limit = parse_rate_limit(response.headers)
        if rate_limit is not None:
            self.rate_limit = rate_limit
        if not 200 <= response.status < 300:
            raise create_api_error(
                status=response.status,
                method="GET",
                url=url,
                body=_error_body(response.body),
                rate_limit=rate_limit,
            )
        text = _decode(response.body)
        if request.text:
            return text
        try:
            return json.loads(text, parse_constant=_reject_constant)
        except ValueError as error:
            raise InvalidResponseError(
                f"GET {url} returned a body that is not valid JSON"
            ) from error

    @staticmethod
    def transport_error(error: Exception, url: str, timeout: float | None) -> KachelmannError:
        if isinstance(error, KachelmannError):
            return error
        if isinstance(error, (TimeoutError, asyncio.TimeoutError)):
            return APITimeoutError(timeout if timeout is not None else math.inf)
        reason = str(error) or type(error).__name__
        return APIConnectionError(f"GET {url} failed: {reason}")

    # -- sync ---------------------------------------------------------------

    def _attempt(self, transport: Transport, request: Request, timeout: float | None) -> Any:
        http_request = self.prepare(request, timeout)
        try:
            response = transport.send(http_request)
        except Exception as error:
            raise self.transport_error(error, http_request.url, timeout) from error
        return self.handle(request, http_request.url, response)

    def send(self, transport: Transport, request: Request, timeout: float | None) -> Any:
        attempt = 0
        while True:
            try:
                return self._attempt(transport, request, timeout)
            except KachelmannError as error:
                delay = (
                    retry_delay(error, attempt, self.retry)
                    if attempt < self.retry.retries
                    else None
                )
                if delay is None:
                    raise
            time.sleep(delay)
            attempt += 1

    # -- async --------------------------------------------------------------

    async def _attempt_async(
        self, transport: AsyncTransport, request: Request, timeout: float | None
    ) -> Any:
        http_request = self.prepare(request, timeout)
        try:
            if timeout is None:
                response = await transport.send(http_request)
            else:
                response = await asyncio.wait_for(transport.send(http_request), timeout)
        except Exception as error:
            raise self.transport_error(error, http_request.url, timeout) from error
        return self.handle(request, http_request.url, response)

    async def send_async(
        self, transport: AsyncTransport, request: Request, timeout: float | None
    ) -> Any:
        attempt = 0
        while True:
            try:
                return await self._attempt_async(transport, request, timeout)
            except KachelmannError as error:
                delay = (
                    retry_delay(error, attempt, self.retry)
                    if attempt < self.retry.retries
                    else None
                )
                if delay is None:
                    raise
            await asyncio.sleep(delay)
            attempt += 1
