"""Runs the shared conformance suite (``../conformance``) against both clients.

Every case runs with :class:`kmw.Kachelmann` and with :class:`kmw.AsyncKachelmann`.
See ``conformance/README.md`` for the case format.
"""

from __future__ import annotations

import asyncio
import inspect
import json
from collections.abc import Callable, Iterator
from datetime import datetime, timezone
from typing import Any
from urllib.parse import parse_qsl, urlsplit

import pytest

import kmw
from kmw import units as kmw_units

from fakes import CONFORMANCE, TEST_KEY, AsyncFakeTransport, FakeTransport

DEFAULT_ORIGIN = "https://api.kachelmannwetter.com"

ERROR_TYPES: dict[str, type[Exception]] = {
    "BadRequest": kmw.BadRequestError,
    "Authentication": kmw.AuthenticationError,
    "PermissionDenied": kmw.PermissionDeniedError,
    "NotFound": kmw.NotFoundError,
    "RateLimit": kmw.RateLimitError,
    "Server": kmw.ServerError,
    "Api": kmw.APIError,
    "Connection": kmw.APIConnectionError,
    "Timeout": kmw.APITimeoutError,
    "InvalidResponse": kmw.InvalidResponseError,
    "MissingApiKey": kmw.MissingAPIKeyError,
    "InvalidArgument": kmw.InvalidArgumentError,
}

# TypeScript method path -> Python method path.
METHODS: dict[str, str] = {
    "current": "current",
    "forecast.standard": "forecast.standard",
    "forecast.advanced": "forecast.advanced",
    "forecast.threeDay": "forecast.three_day",
    "forecast.trend14Days": "forecast.trend_14_days",
    "stations.search": "stations.search",
    "stations.latest": "stations.latest",
    "stations.observations": "stations.observations",
    "tools.astronomy": "tools.astronomy",
    "tools.weatherSymbol": "tools.weather_symbol",
    "tools.weatherSymbolUrl": "tools.weather_symbol_url",
    "photos.counts": "photos.counts",
    "photos.list": "photos.list",
    "photos.get": "photos.get",
    "experimental.climate.stations": "experimental.climate.stations",
    "experimental.climate.search": "experimental.climate.search",
    "experimental.climate.station": "experimental.climate.station",
    "experimental.climate.stripes": "experimental.climate.stripes",
    "experimental.climate.heatmap": "experimental.climate.heatmap",
    "experimental.climate.spaghetti": "experimental.climate.spaghetti",
}

UNIT_FUNCTIONS: dict[str, Callable[..., Any]] = {
    "units.knotsToKmh": kmw_units.knots_to_kmh,
    "units.knotsToMps": kmw_units.knots_to_mps,
    "units.knotsToMph": kmw_units.knots_to_mph,
    "units.mpsToKmh": kmw_units.mps_to_kmh,
    "units.mpsToKnots": kmw_units.mps_to_knots,
    "units.mphToKmh": kmw_units.mph_to_kmh,
    "units.kmhToMps": kmw_units.kmh_to_mps,
    "units.celsiusToFahrenheit": kmw_units.celsius_to_fahrenheit,
    "units.fahrenheitToCelsius": kmw_units.fahrenheit_to_celsius,
    "units.mmToInch": kmw_units.mm_to_inch,
    "units.inchToMm": kmw_units.inch_to_mm,
    "units.classifyWmoCode": kmw_units.classify_wmo_code,
}

# TypeScript option name -> Python keyword argument.
OPTIONS = {
    "minDays": "min_days",
    "windUnit": "wind_unit",
    "comparedYears": "compared_years",
    "from": "start_date",
    "to": "end_date",
}

# Cases that cannot run in Python, with the reason. Keep this empty if possible.
SKIPPED: dict[str, str] = {}


def load_cases() -> list[dict[str, Any]]:
    cases: list[dict[str, Any]] = []
    for path in sorted((CONFORMANCE / "cases").glob("*.json")):
        cases.extend(json.loads(path.read_text(encoding="utf-8")))
    return cases


CASES = load_cases()


@pytest.fixture(autouse=True)
def _no_env_key(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("KACHELMANN_API_KEY", raising=False)


def client_options(spec: dict[str, Any]) -> dict[str, Any]:
    options: dict[str, Any] = {"api_key": spec.get("apiKey", TEST_KEY) or None}
    if "auth" in spec:
        options["auth"] = spec["auth"]
    if "units" in spec:
        options["units"] = spec["units"]
    if "headers" in spec:
        options["headers"] = spec["headers"]
    if "baseUrl" in spec:
        options["base_url"] = spec["baseUrl"]
    if "timeout" in spec:
        options["timeout"] = spec["timeout"] / 1000
    if "retry" in spec:
        retry = spec["retry"]
        delays = {
            name: retry[key] / 1000
            for key, name in (("minDelay", "min_delay"), ("maxDelay", "max_delay"))
            if key in retry
        }
        options["retry"] = kmw.RetryOptions(retries=retry.get("retries", 0), **delays)
    return options


def split_args(args: list[Any]) -> tuple[list[Any], dict[str, Any]]:
    """The last object without ``lat`` holds the options."""
    if args and isinstance(args[-1], dict) and "lat" not in args[-1]:
        options: dict[str, Any] = {}
        for key, value in args[-1].items():
            options[OPTIONS.get(key) or key] = value
        return args[:-1], options
    return args, {}


def resolve(client: Any, path: str) -> Callable[..., Any]:
    target = client
    for name in path.split("."):
        target = getattr(target, name)
    return target  # type: ignore[no-any-return]


def loose_equal(expected: Any, actual: Any, where: str = "$") -> None:
    """Expected ``None`` matches a missing key, extra keys are allowed, numbers by value."""
    if isinstance(expected, dict):
        assert isinstance(actual, dict), f"{where}: expected an object, got {actual!r}"
        for key, value in expected.items():
            if value is None and key not in actual:
                continue
            assert key in actual, f"{where}.{key}: missing"
            loose_equal(value, actual[key], f"{where}.{key}")
    elif isinstance(expected, list):
        assert isinstance(actual, list), f"{where}: expected a list, got {actual!r}"
        assert len(actual) == len(expected), f"{where}: {len(actual)} items, want {len(expected)}"
        for index, (want, got) in enumerate(zip(expected, actual, strict=True)):
            loose_equal(want, got, f"{where}[{index}]")
    elif isinstance(expected, bool) or expected is None or isinstance(expected, str):
        assert type(actual) is type(expected), f"{where}: {actual!r} != {expected!r}"
        assert actual == expected, f"{where}: {actual!r} != {expected!r}"
    elif isinstance(expected, (int, float)):
        assert isinstance(actual, (int, float)), f"{where}: {actual!r} is not a number"
        assert not isinstance(actual, bool), f"{where}: {actual!r} is not a number"
        assert actual == expected, f"{where}: {actual} != {expected}"
    else:
        raise AssertionError(f"{where}: unsupported expected value {expected!r}")


def iso(value: str) -> datetime:
    return datetime.fromisoformat(value.replace("Z", "+00:00")).astimezone(timezone.utc)


def check_requests(case: dict[str, Any], transport: FakeTransport | AsyncFakeTransport) -> None:
    assert not transport.overflow, "the call sent more requests than there are responses"
    want = case["expect"].get("requests", [])
    got = transport.requests
    assert len(got) == len(want), f"sent {len(got)} requests, want {len(want)}"
    for expected, actual in zip(want, got, strict=True):
        url = urlsplit(actual.url)
        assert f"{url.scheme}://{url.netloc}" == expected.get("origin", DEFAULT_ORIGIN)
        assert url.path == expected["path"]
        pairs = parse_qsl(url.query, keep_blank_values=True)
        assert len({k for k, _ in pairs}) == len(pairs), f"repeated query keys: {url.query}"
        assert dict(pairs) == expected["query"]
        headers = {k.lower(): v for k, v in actual.headers.items()}
        for name, value in expected.get("headers", {}).items():
            assert headers.get(name) == value, f"header {name}: {headers.get(name)!r} != {value!r}"
        for name in expected.get("absentHeaders", []):
            assert name not in headers, f"header {name} must not be sent"


def check_error(case: dict[str, Any], error: Exception | None) -> None:
    spec = case["expect"].get("error")
    if spec is None:
        if error is not None:
            raise error
        return
    assert error is not None, f"expected a {spec['type']} error"
    assert type(error) is ERROR_TYPES[spec["type"]], f"got {type(error).__name__}: {error}"
    message = str(error)
    if "status" in spec:
        assert isinstance(error, kmw.APIError)
        assert error.status == spec["status"]
    if "problem" in spec:
        assert isinstance(error, kmw.APIError)
        loose_equal(spec["problem"], error.problem)
    if "retryAfter" in spec:
        assert isinstance(error, kmw.RateLimitError)
        assert error.retry_after == iso(spec["retryAfter"])
    for text in spec.get("messageContains", []):
        assert text in message, f"{text!r} not in {message!r}"
    for text in spec.get("messageNotContains", []):
        assert text not in message, f"{text!r} in {message!r}"


def check_result(case: dict[str, Any], result: Any) -> None:
    expect = case["expect"]
    if expect.get("golden"):
        golden = json.loads((CONFORMANCE / "results" / f"{case['id']}.json").read_text("utf-8"))
        loose_equal(golden, result)
    if "result" in expect:
        loose_equal(expect["result"], result)


def check_rate_limit(case: dict[str, Any], client: Any) -> None:
    want = case["expect"].get("rateLimit")
    if want is None:
        return
    info = client.rate_limit
    assert info is not None, "no rate limit info"
    actual: dict[str, Any] = {"limit": info.limit, "remaining": info.remaining}
    if info.retry_after is not None:
        actual["retryAfter"] = info.retry_after
    expected = dict(want)
    if "retryAfter" in expected:
        expected["retryAfter"] = iso(expected["retryAfter"])
        assert actual.get("retryAfter") == expected.pop("retryAfter")
    loose_equal(expected, actual)


def case_params(*, client_calls_only: bool = False) -> Iterator[Any]:
    for case in CASES:
        if client_calls_only and case["call"]["method"] in UNIT_FUNCTIONS:
            continue
        marks = [pytest.mark.skip(reason=SKIPPED[case["id"]])] if case["id"] in SKIPPED else []
        yield pytest.param(case, id=case["id"], marks=marks)


def test_every_method_is_mapped() -> None:
    methods = {case["call"]["method"] for case in CASES}
    assert methods <= METHODS.keys() | UNIT_FUNCTIONS.keys()
    assert len(CASES) >= 128


@pytest.mark.parametrize("case", list(case_params()))
def test_sync(case: dict[str, Any]) -> None:
    transport = FakeTransport(case.get("responses", []))
    method = case["call"]["method"]
    args, options = split_args(list(case["call"].get("args", [])))
    client: kmw.Kachelmann | None = None
    result: Any = None
    error: Exception | None = None
    try:
        client = kmw.Kachelmann(**client_options(case.get("client", {})), transport=transport)
        if method in UNIT_FUNCTIONS:
            result = UNIT_FUNCTIONS[method](*args, **options)
        else:
            result = resolve(client, METHODS[method])(*args, **options)
    except kmw.KachelmannError as caught:
        error = caught
    check_requests(case, transport)
    check_error(case, error)
    if error is None:
        check_result(case, result)
    if client is not None:
        check_rate_limit(case, client)


# The unit helpers are plain functions without a client: test_sync covers them.
@pytest.mark.parametrize("case", list(case_params(client_calls_only=True)))
def test_async(case: dict[str, Any]) -> None:
    method = case["call"]["method"]
    transport = AsyncFakeTransport(case.get("responses", []))
    args, options = split_args(list(case["call"].get("args", [])))

    async def run() -> tuple[Any, Any, Exception | None]:
        client: kmw.AsyncKachelmann | None = None
        try:
            options_ = client_options(case.get("client", {}))
            client = kmw.AsyncKachelmann(**options_, transport=transport)
            result = resolve(client, METHODS[method])(*args, **options)
            if inspect.isawaitable(result):
                result = await result
        except kmw.KachelmannError as caught:
            return client, None, caught
        return client, result, None

    client, result, error = asyncio.run(run())
    check_requests(case, transport)
    check_error(case, error)
    if error is None:
        check_result(case, result)
    if client is not None:
        check_rate_limit(case, client)
