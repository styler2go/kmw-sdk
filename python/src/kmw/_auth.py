"""Credentials: API key, or enterprise Basic/Bearer authentication."""

from __future__ import annotations

import base64
import re
from collections.abc import Mapping
from dataclasses import dataclass, field
from typing import Any, NamedTuple

from .errors import InvalidArgumentError

__all__ = ["Auth", "BasicAuth", "BearerAuth"]


@dataclass(frozen=True)
class BasicAuth:
    """HTTP Basic authentication. **Enterprise only.**

    The API documents it as "currently for internal and enterprise use only".
    Use it only if Meteologix told you to.
    """

    username: str
    """User name. Must not contain a colon (RFC 7617)."""
    password: str = field(repr=False)


@dataclass(frozen=True)
class BearerAuth:
    """HTTP Bearer authentication with a token issued by Meteologix. **Enterprise only.**

    The API documents it as "currently for internal and enterprise use only".
    Use it only if Meteologix told you to.
    """

    token: str = field(repr=False)
    """The token, sent as ``Authorization: Bearer <token>``."""


Auth = BasicAuth | BearerAuth | Mapping[str, Any]
"""Enterprise credentials: a :class:`BasicAuth`, a :class:`BearerAuth`, or a mapping
like ``{"type": "bearer", "token": "..."}`` or
``{"type": "basic", "username": "...", "password": "..."}``."""


class Credentials(NamedTuple):
    """The header that carries the credentials."""

    header: str
    value: str

    def __repr__(self) -> str:
        return f"Credentials(header={self.header!r}, value='***')"


_TOKEN = re.compile(r"[\x21-\x7e]+")


def _non_empty(value: object, name: str) -> str:
    if not isinstance(value, str) or value.strip() == "":
        raise InvalidArgumentError(f"{name} must be a non-empty string")
    return value


def _basic(username: object, password: object) -> Credentials:
    user = _non_empty(username, "auth.username")
    if ":" in user:
        raise InvalidArgumentError("auth.username must not contain a colon")
    if not isinstance(password, str):
        raise InvalidArgumentError("auth.password must be a string")
    token = base64.b64encode(f"{user}:{password}".encode()).decode("ascii")
    return Credentials("Authorization", f"Basic {token}")


def _bearer(token: object) -> Credentials:
    value = _non_empty(token, "auth.token").strip()
    if _TOKEN.fullmatch(value) is None:
        raise InvalidArgumentError("auth.token must not contain whitespace or non-ASCII characters")
    return Credentials("Authorization", f"Bearer {value}")


def resolve_credentials(
    api_key: object, auth: object, env_api_key: str | None
) -> Credentials | None:
    """Turns the client options into the header to send. Messages never contain secrets."""
    if api_key is not None and not isinstance(api_key, str):
        raise InvalidArgumentError("api_key must be a string")
    key = api_key.strip() if api_key else ""
    if auth is None:
        resolved = key or (env_api_key or "").strip()
        return Credentials("X-API-Key", resolved) if resolved else None
    if key:
        raise InvalidArgumentError("Pass either `api_key` or `auth`, not both")
    if isinstance(auth, BasicAuth):
        return _basic(auth.username, auth.password)
    if isinstance(auth, BearerAuth):
        return _bearer(auth.token)
    if not isinstance(auth, Mapping):
        raise InvalidArgumentError("auth must be BasicAuth, BearerAuth or a mapping")
    kind = auth.get("type")
    if kind == "basic":
        return _basic(auth.get("username"), auth.get("password"))
    if kind == "bearer":
        return _bearer(auth.get("token"))
    raise InvalidArgumentError(f'auth.type must be "basic" or "bearer", got {kind!r}')
