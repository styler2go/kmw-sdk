"""``client.location(...)``: bound methods send the same requests as the direct calls."""

from __future__ import annotations

import asyncio
from collections.abc import Callable
from typing import Any

import pytest

import kmw

from fakes import TEST_KEY, AsyncFakeTransport, FakeTransport

AT = {"lat": 52.5219, "lon": 13.4132}

FIXTURES = {
    "current": "current",
    "standard": "forecast-standard",
    "advanced": "forecast-standard",
    "three_day": "forecast-3day",
    "trend": "forecast-trend14days",
    "search": "station-search",
    "astronomy": "astronomy",
}

# name -> (direct call, bound call); both get the same keyword arguments.
Pair = tuple[Callable[..., Any], Callable[..., Any]]


def sync_pairs(client: kmw.Kachelmann, place: kmw.LocationClient) -> dict[str, Pair]:
    return {
        "current": (lambda **kw: client.current(AT, **kw), place.current),
        "standard": (lambda **kw: client.forecast.standard(AT, "3h", **kw),
                     lambda **kw: place.forecast.standard("3h", **kw)),
        "advanced": (lambda **kw: client.forecast.advanced(AT, "1h", **kw),
                     lambda **kw: place.forecast.advanced("1h", **kw)),
        "three_day": (lambda **kw: client.forecast.three_day(AT, min_days=3, model="ICON", **kw),
                      lambda **kw: place.forecast.three_day(min_days=3, model="ICON", **kw)),
        "trend": (lambda **kw: client.forecast.trend_14_days(AT, **kw),
                  place.forecast.trend_14_days),
        "search": (lambda **kw: client.stations.search(AT, radius=20, **kw),
                   lambda **kw: place.stations.search(radius=20, **kw)),
        "astronomy": (lambda **kw: client.tools.astronomy(AT, **kw), place.tools.astronomy),
    }  # fmt: skip


def async_pairs(client: kmw.AsyncKachelmann, place: kmw.AsyncLocationClient) -> dict[str, Pair]:
    return {
        "current": (lambda **kw: client.current(AT, **kw), place.current),
        "standard": (lambda **kw: client.forecast.standard(AT, "3h", **kw),
                     lambda **kw: place.forecast.standard("3h", **kw)),
        "advanced": (lambda **kw: client.forecast.advanced(AT, "1h", **kw),
                     lambda **kw: place.forecast.advanced("1h", **kw)),
        "three_day": (lambda **kw: client.forecast.three_day(AT, min_days=3, model="ICON", **kw),
                      lambda **kw: place.forecast.three_day(min_days=3, model="ICON", **kw)),
        "trend": (lambda **kw: client.forecast.trend_14_days(AT, **kw),
                  place.forecast.trend_14_days),
        "search": (lambda **kw: client.stations.search(AT, radius=20, **kw),
                   lambda **kw: place.stations.search(radius=20, **kw)),
        "astronomy": (lambda **kw: client.tools.astronomy(AT, **kw), place.tools.astronomy),
    }  # fmt: skip


def responses(name: str) -> list[dict[str, Any]]:
    return [{"fixture": FIXTURES[name]}, {"fixture": FIXTURES[name]}]


UNIT_KWARGS: dict[str, dict[str, Any]] = {"search": {}, "astronomy": {}}


@pytest.mark.parametrize("raw", [False, True])
@pytest.mark.parametrize("name", list(FIXTURES))
def test_sync_bound_methods_match_direct_calls(name: str, raw: bool) -> None:
    transport = FakeTransport(responses(name))
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=transport)
    direct, bound = sync_pairs(client, client.location(AT))[name]
    kwargs: dict[str, Any] = UNIT_KWARGS.get(name, {"units": "imperial"})
    expected = direct(raw=raw, timeout=5, **kwargs)
    actual = bound(raw=raw, timeout=5, **kwargs)
    assert actual == expected
    first, second = transport.requests
    assert second.url == first.url
    assert second.headers == first.headers
    assert second.timeout == first.timeout == 5


@pytest.mark.parametrize("name", list(FIXTURES))
def test_async_bound_methods_match_direct_calls(name: str) -> None:
    transport = AsyncFakeTransport(responses(name))

    async def run() -> tuple[Any, Any]:
        client = kmw.AsyncKachelmann(api_key=TEST_KEY, transport=transport)
        direct, bound = async_pairs(client, client.location(AT))[name]
        return await direct(), await bound()

    expected, actual = asyncio.run(run())
    assert actual == expected
    first, second = transport.requests
    assert second.url == first.url


def test_coordinates_accepts_lng_and_tuples() -> None:
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=FakeTransport())
    assert client.location({"lat": 52.5, "lng": 13}).coordinates == {"lat": 52.5, "lon": 13}
    assert client.location((-90, 180)).coordinates == {"lat": -90, "lon": 180}
    assert client.location({"lat": 1, "lon": 2, "lng": 2}).coordinates == {"lat": 1, "lon": 2}
    station = {"id": "10389", "name": "Berlin", "lat": 52.5, "lon": 13.4, "alt": 48}
    assert client.location(station).coordinates == {"lat": 52.5, "lon": 13.4}


@pytest.mark.parametrize(
    "location",
    [{"lat": 91, "lon": 0}, {"lat": 0}, {"lat": 0, "lon": 1, "lng": 2}, {"lat": "52", "lon": 13}],
)
def test_invalid_location_raises_immediately(location: Any) -> None:
    transport = FakeTransport()
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=transport)
    with pytest.raises(kmw.InvalidArgumentError):
        client.location(location)
    async_client = kmw.AsyncKachelmann(api_key=TEST_KEY, transport=AsyncFakeTransport())
    with pytest.raises(kmw.InvalidArgumentError):
        async_client.location(location)
    assert transport.requests == []


def test_coordinates_are_a_copy() -> None:
    place = kmw.Kachelmann(api_key=TEST_KEY, transport=FakeTransport()).location(AT)
    place.coordinates["lat"] = 0
    assert place.coordinates == AT
    assert repr(place) == "LocationClient(lat=52.5219, lon=13.4132)"


def test_bound_methods_use_the_client_defaults() -> None:
    transport = FakeTransport([{"fixture": "current"}])
    client = kmw.Kachelmann(api_key=TEST_KEY, units="imperial", transport=transport)
    client.location(AT).current()
    assert transport.requests[0].url == (
        "https://api.kachelmannwetter.com/v02/current/52.5219/13.4132?units=imperial"
    )
