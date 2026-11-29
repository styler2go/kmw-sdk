"""The httpx transport of :class:`kmw.AsyncKachelmann`, driven by ``httpx.MockTransport``."""

from __future__ import annotations

import asyncio
from collections.abc import Callable
from typing import Any

import httpx
import pytest

import kmw

from fakes import TEST_KEY

AT = {"lat": 52.5219, "lon": 13.4132}
BODY = {"lat": 1, "lon": 2, "dailyData": {"0": {"dateTime": "2030-01-01"}}}

Handler = Callable[[httpx.Request], httpx.Response]


def _client(handler: Handler, **options: Any) -> tuple[kmw.AsyncKachelmann, httpx.AsyncClient]:
    http = httpx.AsyncClient(transport=httpx.MockTransport(handler))
    transport = kmw.HttpxTransport(http)
    return kmw.AsyncKachelmann(api_key=TEST_KEY, transport=transport, **options), http


def test_request_and_response_mapping() -> None:
    seen: list[httpx.Request] = []

    def handler(request: httpx.Request) -> httpx.Response:
        seen.append(request)
        headers = {"X-RateLimit-Limit": "700", "X-RateLimit-Remaining": "699"}
        return httpx.Response(200, json=BODY, headers=headers)

    async def run() -> Any:
        client, http = _client(handler)
        async with http:
            result = await client.tools.astronomy(AT, timeout=3)
            assert client.rate_limit is not None
            assert client.rate_limit.remaining == 699
            return result

    result = asyncio.run(run())
    assert result["dailyData"] == [{"dateTime": "2030-01-01"}]
    request = seen[0]
    assert (
        str(request.url) == "https://api.kachelmannwetter.com/v02/tools/astronomy/52.5219/13.4132"
    )
    assert request.headers["x-api-key"] == TEST_KEY
    assert request.headers["accept"] == "application/json"
    assert request.extensions["timeout"]["read"] == 3


def test_api_errors() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(404, json={"title": "Not Found", "status": 404})

    async def run() -> None:
        client, http = _client(handler)
        async with http:
            await client.stations.latest("unknown")

    with pytest.raises(kmw.NotFoundError) as caught:
        asyncio.run(run())
    assert caught.value.problem is not None
    assert caught.value.problem["title"] == "Not Found"


def test_redirects_are_not_followed() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(302, headers={"Location": "https://example.invalid/"})

    async def run() -> None:
        client, http = _client(handler)
        async with http:
            await client.tools.astronomy(AT)

    with pytest.raises(kmw.APIError) as caught:
        asyncio.run(run())
    assert caught.value.status == 302


@pytest.mark.parametrize(
    ("error", "expected"),
    [
        (httpx.ReadTimeout("read timed out"), kmw.APITimeoutError),
        (httpx.ConnectError("connection refused"), kmw.APIConnectionError),
    ],
)
def test_transport_errors(error: Exception, expected: type[Exception]) -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        raise error

    async def run() -> None:
        client, http = _client(handler, timeout=0.5)
        async with http:
            await client.tools.astronomy(AT)

    with pytest.raises(expected):
        asyncio.run(run())


def test_retries_with_async_sleep(monkeypatch: pytest.MonkeyPatch) -> None:
    sleeps: list[float] = []

    async def fake_sleep(delay: float) -> None:
        sleeps.append(delay)

    monkeypatch.setattr("kmw._core.asyncio.sleep", fake_sleep)
    statuses = iter([503, 200])

    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(next(statuses), json=BODY)

    async def run() -> Any:
        retry = kmw.RetryOptions(retries=1, min_delay=1, max_delay=1)
        client, http = _client(handler, retry=retry)
        async with http:
            return await client.tools.astronomy(AT)

    assert asyncio.run(run())["lat"] == 1
    assert len(sleeps) == 1


def test_aclose_only_closes_its_own_client() -> None:
    async def run() -> tuple[bool, bool]:
        http = httpx.AsyncClient(transport=httpx.MockTransport(lambda r: httpx.Response(200)))
        async with kmw.AsyncKachelmann(api_key=TEST_KEY, transport=kmw.HttpxTransport(http)):
            pass
        borrowed_open = not http.is_closed
        await http.aclose()
        own = kmw.HttpxTransport()
        await own.aclose()
        return borrowed_open, own._client.is_closed

    assert asyncio.run(run()) == (True, True)


def test_default_transport_is_httpx() -> None:
    async def run() -> Any:
        client = kmw.AsyncKachelmann(api_key=TEST_KEY)
        transport = client._transport
        await client.aclose()
        return transport

    assert isinstance(asyncio.run(run()), kmw.HttpxTransport)
