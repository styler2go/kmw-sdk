"""Errors raised by the SDK. Every error derives from :class:`KachelmannError`."""

from __future__ import annotations

from typing import TYPE_CHECKING, Any

if TYPE_CHECKING:
    from datetime import datetime

    from ._rate_limit import RateLimitInfo

__all__ = [
    "PERMISSION_DENIED_HINT",
    "APIConnectionError",
    "APIError",
    "APITimeoutError",
    "AuthenticationError",
    "BadRequestError",
    "InvalidArgumentError",
    "InvalidResponseError",
    "KachelmannError",
    "MissingAPIKeyError",
    "NotFoundError",
    "PermissionDeniedError",
    "RateLimitError",
    "ServerError",
]

PERMISSION_DENIED_HINT = (
    "Your API key does not cover this request. Keys of some plans (e.g. Hobby, Smart-Home) "
    'only work for the API locations set under "Manage API locations" at '
    "https://accounts.meteologix.com/subscriptions. Other causes: an endpoint or station "
    "outside your plan, or a station search radius above 25 km."
)
"""Appended to the message of every :class:`PermissionDeniedError`."""


class KachelmannError(Exception):
    """Base class of every error raised by this SDK."""


class APIError(KachelmannError):
    """The API answered with a non-2xx status code."""

    status: int
    """HTTP status code."""
    method: str
    url: str
    """Request URL. The credentials are sent as a header and never appear here."""
    problem: dict[str, Any] | None
    """Problem details (``type``, ``title``, ``status``, ``detail``), if the body contained any."""
    body: Any
    """Response body: parsed JSON, text (truncated to 2000 characters) or ``None``."""
    rate_limit: RateLimitInfo | None
    """Rate-limit headers of the failed response, if present."""

    def __init__(
        self,
        *,
        status: int,
        method: str,
        url: str,
        body: Any = None,
        rate_limit: RateLimitInfo | None = None,
        hint: str | None = None,
    ) -> None:
        problem = body if isinstance(body, dict) and ("title" in body or "detail" in body) else None
        reason = ""
        if problem is not None:
            reason = ": ".join(str(p) for p in (problem.get("title"), problem.get("detail")) if p)
        message = f"{method} {url} failed with HTTP {status}"
        if reason:
            message += f" ({reason})"
        if hint:
            message += f". {hint}"
        super().__init__(message)
        self.status = status
        self.method = method
        self.url = url
        self.problem = problem
        self.body = body
        self.rate_limit = rate_limit


class BadRequestError(APIError):
    """HTTP 400: a parameter is invalid or out of bounds."""


class AuthenticationError(APIError):
    """HTTP 401: the API key is missing or wrong."""


class PermissionDeniedError(APIError):
    """HTTP 403: your subscription does not cover this resource.

    Typical causes: a location or station outside the API locations set in the
    account portal (Hobby plans allow two), an endpoint your plan lacks, or a
    station search radius above 25 km. :attr:`problem` contains the API's
    explanation; the message contains it too, followed by a hint about these
    causes.
    """

    def __init__(
        self,
        *,
        status: int,
        method: str,
        url: str,
        body: Any = None,
        rate_limit: RateLimitInfo | None = None,
        hint: str | None = PERMISSION_DENIED_HINT,
    ) -> None:
        super().__init__(
            status=status, method=method, url=url, body=body, rate_limit=rate_limit, hint=hint
        )


class NotFoundError(APIError):
    """HTTP 404: the resource does not exist (e.g. an unknown weather symbol)."""


class RateLimitError(APIError):
    """HTTP 429: the per-minute or per-day request limit was exceeded."""

    @property
    def retry_after(self) -> datetime | None:
        """When requests are allowed again (from ``x-ratelimit-retry-after``), if known."""
        return self.rate_limit.retry_after if self.rate_limit else None


class ServerError(APIError):
    """HTTP 5xx: the API had an internal problem."""


class APITimeoutError(KachelmannError):
    """The request did not complete within the configured timeout."""

    timeout: float
    """The timeout that expired, in seconds."""

    def __init__(self, timeout: float) -> None:
        super().__init__(f"Request timed out after {timeout:g} s")
        self.timeout = timeout


class APIConnectionError(KachelmannError):
    """The request failed before a response arrived (DNS, TCP, TLS, ...).

    The original exception is available as ``__cause__``.
    """


class MissingAPIKeyError(KachelmannError):
    """A request needs an API key, but none was configured.

    Neither ``api_key``, ``KACHELMANN_API_KEY`` nor enterprise ``auth`` was set.
    Raised before any network traffic.
    """

    def __init__(self) -> None:
        super().__init__(
            "No API key configured. Pass `api_key` to `Kachelmann()` or set the "
            "KACHELMANN_API_KEY environment variable."
        )


class InvalidResponseError(KachelmannError):
    """The API answered with 2xx, but the body could not be parsed or has an unexpected shape."""


class InvalidArgumentError(KachelmannError, ValueError):
    """An argument or client option is invalid. Raised before any network traffic.

    Messages never contain credentials.
    """


def create_api_error(
    *, status: int, method: str, url: str, body: Any, rate_limit: RateLimitInfo | None
) -> APIError:
    """Maps an HTTP status code to the most specific error class."""
    classes: dict[int, type[APIError]] = {
        400: BadRequestError,
        401: AuthenticationError,
        403: PermissionDeniedError,
        404: NotFoundError,
        429: RateLimitError,
    }
    cls = classes.get(status, ServerError if status >= 500 else APIError)
    return cls(status=status, method=method, url=url, body=body, rate_limit=rate_limit)
