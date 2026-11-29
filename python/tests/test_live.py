"""Live tests against the real API. They are opt-in only::

    KACHELMANN_LIVE_TEST=1 KACHELMANN_API_KEY=... uv run pytest tests/test_live.py -v

Without both variables every test is skipped. A run makes about 15 read-only
requests; mind your plan's daily limit. The key is only read from the
environment and never logged.
"""

from __future__ import annotations

import asyncio
import contextlib
import os

import pytest

import kmw

# A public place (Berlin, Alexanderplatz), not anyone's home.
PLACE = {"lat": 52.5219, "lon": 13.4132}

pytestmark = pytest.mark.skipif(
    os.environ.get("KACHELMANN_LIVE_TEST") != "1"
    or not os.environ.get("KACHELMANN_API_KEY", "").strip(),
    reason="live tests need KACHELMANN_LIVE_TEST=1 and KACHELMANN_API_KEY",
)


@pytest.fixture
def client() -> kmw.Kachelmann:
    return kmw.Kachelmann(retry=1, timeout=30)


def test_current(client: kmw.Kachelmann) -> None:
    current = client.current(PLACE)
    assert current["systemOfUnits"] == "metric"
    assert current["data"]
    assert client.rate_limit is not None
    assert client.rate_limit.limit is not None
    assert client.rate_limit.limit > 0


def test_forecasts(client: kmw.Kachelmann) -> None:
    assert client.forecast.standard(PLACE, "3h")["data"]
    advanced = client.forecast.advanced(PLACE, "1h", units="imperial")
    assert advanced["systemOfUnits"] == "imperial"
    assert advanced["data"]
    three_day = client.forecast.three_day(PLACE)
    assert three_day["data"]
    assert three_day["data"][0]["timeOfDay"]
    assert client.forecast.trend_14_days(PLACE)["data"]


def test_stations(client: kmw.Kachelmann) -> None:
    stations = client.stations.search(PLACE, radius=kmw.STATION_SEARCH_MAX_RADIUS_KM)
    assert stations, "no stations found"
    station_id = stations[0]["id"]
    assert isinstance(client.stations.latest(station_id)["data"], dict)
    # Plans without station history answer 403.
    with contextlib.suppress(kmw.PermissionDeniedError):
        client.stations.observations(station_id, "1h", threshold={"temp": 0})


def test_tools(client: kmw.Kachelmann) -> None:
    assert client.tools.astronomy(PLACE)["dailyData"]
    assert "<svg" in client.tools.weather_symbol("partlycloudy")


def test_weather_symbol_without_key(monkeypatch: pytest.MonkeyPatch) -> None:
    """The symbol endpoint needs no key, which ``weather_symbol_url`` relies on."""
    monkeypatch.delenv("KACHELMANN_API_KEY")
    assert "<svg" in kmw.Kachelmann().tools.weather_symbol("sunshine")


def test_climate(client: kmw.Kachelmann) -> None:
    """Customer keys may be rejected by the experimental climate endpoints."""
    with contextlib.suppress(kmw.AuthenticationError, kmw.PermissionDeniedError):
        client.experimental.climate.search("Berlin")


def test_photos(client: kmw.Kachelmann) -> None:
    assert isinstance(client.photos.counts(), dict)


def test_async_location() -> None:
    async def run() -> None:
        async with kmw.AsyncKachelmann(retry=1, timeout=30) as client:
            place = client.location(PLACE)
            assert (await place.current())["data"]
            assert (await place.tools.astronomy())["dailyData"]

    asyncio.run(run())
