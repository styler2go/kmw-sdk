"""Smoke test for an installed wheel. Run it outside the source tree:

    python scripts/smoke.py           # httpx must not be installed
    python scripts/smoke.py --async   # installed with the [async] extra

Makes no network requests.
"""

from __future__ import annotations

import asyncio
import importlib.util
import sys
from pathlib import Path
from typing import Any

import kmw
from kmw import HttpRequest, HttpResponse

BODY = b'{"lat": 1, "lon": 2, "dailyData": {"0": {"dateTime": "2030-01-01"}}}'
RESPONSE = HttpResponse(200, {"content-type": "application/json"}, BODY)


class Transport:
    def send(self, request: HttpRequest) -> HttpResponse:
        return RESPONSE


class AsyncTransport:
    async def send(self, request: HttpRequest) -> HttpResponse:
        return RESPONSE


def main() -> None:
    with_async = "--async" in sys.argv[1:]
    package = Path(kmw.__file__).parent
    assert "site-packages" in package.parts, f"kmw imported from the source tree: {package}"
    assert (package / "py.typed").is_file(), "py.typed is missing"

    client = kmw.Kachelmann(api_key="test-key-not-real", transport=Transport())
    days: Any = client.location({"lat": 1, "lng": 2}).tools.astronomy()["dailyData"]
    assert days == [{"dateTime": "2030-01-01"}], days

    async def run() -> None:
        client = kmw.AsyncKachelmann(api_key="test-key-not-real", transport=AsyncTransport())
        async with client:
            assert (await client.tools.astronomy((1, 2)))["dailyData"] == days

    asyncio.run(run())

    has_httpx = importlib.util.find_spec("httpx") is not None
    assert has_httpx == with_async, f"httpx installed: {has_httpx}, expected {with_async}"
    if with_async:
        default = kmw.AsyncKachelmann(api_key="test-key-not-real")
        assert isinstance(default._transport, kmw.HttpxTransport)
        asyncio.run(default.aclose())
    else:
        message = ""
        try:
            kmw.AsyncKachelmann(api_key="test-key-not-real")
        except ImportError as error:
            message = str(error)
        assert "kmw-sdk[async]" in message, (
            f"AsyncKachelmann() must fail without httpx: {message!r}"
        )
    print(f"kmw {kmw.__version__}: ok ({'with' if with_async else 'without'} httpx)")


if __name__ == "__main__":
    main()
