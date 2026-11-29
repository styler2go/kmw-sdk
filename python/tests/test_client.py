"""Unit tests for behaviour the conformance suite leaves out: environment, clock, transport."""

from __future__ import annotations

import http.server
import subprocess
import sys
import threading
import time
from collections.abc import Iterator
from datetime import datetime, timedelta, timezone
from typing import Any

import pytest

import kmw
from kmw._core import retry_delay
from kmw._rate_limit import parse_rate_limit
from kmw._validate import js_number

from fakes import TEST_KEY, FakeTransport, json_response

AT = {"lat": 52.5219, "lon": 13.4132}
ASTRONOMY = {"lat": 1, "lon": 2, "dailyData": {"0": {"dateTime": "2030-01-01"}}}


# -- API key from the environment ----------------------------------------------------


def _key_sent(monkeypatch: pytest.MonkeyPatch, env: str | None, **options: Any) -> str | None:
    if env is None:
        monkeypatch.delenv("KACHELMANN_API_KEY", raising=False)
    else:
        monkeypatch.setenv("KACHELMANN_API_KEY", env)
    transport = FakeTransport([json_response(ASTRONOMY)])
    kmw.Kachelmann(transport=transport, **options).tools.astronomy(AT)
    headers = {k.lower(): v for k, v in transport.requests[0].headers.items()}
    return headers.get("x-api-key") or headers.get("authorization")


def test_env_key_is_used_without_api_key(monkeypatch: pytest.MonkeyPatch) -> None:
    assert _key_sent(monkeypatch, " env-key-not-real ") == "env-key-not-real"


def test_explicit_api_key_wins(monkeypatch: pytest.MonkeyPatch) -> None:
    assert _key_sent(monkeypatch, "env-key-not-real", api_key=TEST_KEY) == TEST_KEY


def test_blank_api_key_falls_back_to_env(monkeypatch: pytest.MonkeyPatch) -> None:
    assert _key_sent(monkeypatch, "env-key-not-real", api_key="  ") == "env-key-not-real"


def test_auth_ignores_env(monkeypatch: pytest.MonkeyPatch) -> None:
    sent = _key_sent(monkeypatch, "env-key-not-real", auth=kmw.BearerAuth("token-not-real"))
    assert sent == "Bearer token-not-real"


def test_missing_key_without_env(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("KACHELMANN_API_KEY", raising=False)
    transport = FakeTransport()
    with pytest.raises(kmw.MissingAPIKeyError, match="KACHELMANN_API_KEY"):
        kmw.Kachelmann(transport=transport).current(AT)
    assert transport.requests == []


def test_secrets_stay_out_of_reprs() -> None:
    assert "pw-not-real" not in repr(kmw.BasicAuth("user", "pw-not-real"))
    assert "token-not-real" not in repr(kmw.BearerAuth("token-not-real"))
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=FakeTransport())
    assert TEST_KEY not in repr(client)
    assert TEST_KEY not in repr(client._core.credentials)


# -- request basics -------------------------------------------------------------------


def test_default_user_agent_and_custom_override() -> None:
    transport = FakeTransport([json_response(ASTRONOMY), json_response(ASTRONOMY)])
    kmw.Kachelmann(api_key=TEST_KEY, transport=transport).tools.astronomy(AT)
    custom = kmw.Kachelmann(api_key=TEST_KEY, transport=transport, headers={"user-agent": "app/1"})
    custom.tools.astronomy(AT)
    assert transport.requests[0].headers["User-Agent"] == f"kmw-sdk-python/{kmw.__version__}"
    assert transport.requests[1].headers["user-agent"] == "app/1"
    assert "User-Agent" not in transport.requests[1].headers


def test_raw_returns_the_body_unchanged() -> None:
    transport = FakeTransport([json_response(ASTRONOMY)])
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=transport)
    assert client.tools.astronomy(AT, raw=True) == ASTRONOMY


def test_tuple_location_and_number_formatting() -> None:
    transport = FakeTransport([json_response(ASTRONOMY)])
    kmw.Kachelmann(api_key=TEST_KEY, transport=transport).tools.astronomy((52.0, -0.000001))
    assert transport.requests[0].url.endswith("/tools/astronomy/52/-0.000001")


@pytest.mark.parametrize(
    ("value", "text"),
    [
        (12.0, "12"),
        (-0.0, "0"),
        (0.1, "0.1"),
        (1e21, "1e+21"),
        (1e-7, "1e-7"),
        (123456789012345680000.0, "123456789012345680000"),
        (1.5e-6, "0.0000015"),
        (52.52, "52.52"),
        (2**53, "9007199254740992"),
    ],
)
def test_js_number(value: float, text: str) -> None:
    assert js_number(value) == text


# -- retries ----------------------------------------------------------------------------


def test_retry_delay_backoff_is_bounded() -> None:
    retry = kmw.RetryOptions(retries=3, min_delay=0.5, max_delay=10)
    error = kmw.APIConnectionError("GET x failed: boom")
    assert retry_delay(error, 0, retry, rand=lambda: 0) == 0.25
    assert retry_delay(error, 0, retry, rand=lambda: 1) == 0.5
    assert retry_delay(error, 10, retry, rand=lambda: 1) == 10


def _rate_limit_error(retry_after: datetime | None) -> kmw.RateLimitError:
    info = kmw.RateLimitInfo(limit=None, remaining=0, retry_after=retry_after)
    return kmw.RateLimitError(status=429, method="GET", url="u", rate_limit=info)


def test_retry_delay_honours_retry_after() -> None:
    now = datetime(2030, 1, 1, tzinfo=timezone.utc)
    retry = kmw.RetryOptions(retries=1, min_delay=0, max_delay=5)
    assert retry_delay(_rate_limit_error(now + timedelta(seconds=3)), 0, retry, now=now) == 3
    assert retry_delay(_rate_limit_error(now - timedelta(seconds=3)), 0, retry, now=now) == 0
    assert retry_delay(_rate_limit_error(now + timedelta(seconds=6)), 0, retry, now=now) is None


def test_retry_delay_skips_client_errors_and_501() -> None:
    retry = kmw.RetryOptions(retries=1)
    assert retry_delay(kmw.BadRequestError(status=400, method="GET", url="u"), 0, retry) is None
    assert retry_delay(kmw.ServerError(status=501, method="GET", url="u"), 0, retry) is None
    assert retry_delay(kmw.ServerError(status=502, method="GET", url="u"), 0, retry) is not None


def test_retries_sleep_between_attempts(monkeypatch: pytest.MonkeyPatch) -> None:
    sleeps: list[float] = []
    monkeypatch.setattr("kmw._core.time.sleep", sleeps.append)
    transport = FakeTransport([{"status": 503}, {"networkError": True}, json_response(ASTRONOMY)])
    retry = kmw.RetryOptions(retries=2, min_delay=1, max_delay=1)
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=transport, retry=retry)
    result: Any = client.tools.astronomy(AT)
    assert result["dailyData"] == [{"dateTime": "2030-01-01"}]
    assert len(sleeps) == 2
    assert all(0.5 <= s <= 1 for s in sleeps)


@pytest.mark.parametrize("value", [-1, 1.5, True, "2"])
def test_invalid_retry_options(value: Any) -> None:
    with pytest.raises(kmw.InvalidArgumentError):
        kmw.Kachelmann(api_key=TEST_KEY, retry=value)


# -- rate limit headers -----------------------------------------------------------------


def test_rate_limit_header_formats() -> None:
    iso = parse_rate_limit({"x-ratelimit-retry-after": "2030-01-01T00:00:00Z"})
    assert iso is not None
    assert iso.retry_after == datetime(2030, 1, 1, tzinfo=timezone.utc)
    http_date = parse_rate_limit({"x-ratelimit-retry-after": "Tue, 01 Jan 2030 00:00:00 GMT"})
    assert http_date is not None
    assert http_date.retry_after == datetime(2030, 1, 1, tzinfo=timezone.utc)
    seconds = parse_rate_limit({"x-ratelimit-retry-after": "30", "x-ratelimit-limit": "700"})
    assert seconds is not None
    assert seconds.limit == 700
    assert seconds.retry_after is not None
    assert seconds.retry_after > datetime.now(timezone.utc)
    assert parse_rate_limit({"x-ratelimit-limit": "many"}) is None


def test_long_error_bodies_are_truncated() -> None:
    transport = FakeTransport([{"status": 500, "text": "x" * 3000}])
    with pytest.raises(kmw.ServerError) as caught:
        kmw.Kachelmann(api_key=TEST_KEY, transport=transport).tools.astronomy(AT)
    assert caught.value.body == "x" * 2000 + "…"
    assert caught.value.problem is None


# -- the urllib transport against a local server ----------------------------------------


class _Handler(http.server.BaseHTTPRequestHandler):
    def do_GET(self) -> None:
        if self.path.startswith("/v02/slow"):
            time.sleep(0.5)
        if self.path.startswith("/v02/redirect"):
            self.send_response(302)
            self.send_header("Location", "https://example.invalid/")
            self.end_headers()
            return
        body = b'{"lat": 1, "lon": 2, "dailyData": []}'
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("X-RateLimit-Remaining", "5")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, format: str, *args: Any) -> None:
        pass


@pytest.fixture
def server() -> Iterator[str]:
    httpd = http.server.ThreadingHTTPServer(("127.0.0.1", 0), _Handler)
    httpd.daemon_threads = True
    thread = threading.Thread(target=httpd.serve_forever, daemon=True)
    thread.start()
    try:
        yield f"http://127.0.0.1:{httpd.server_address[1]}/v02"
    finally:
        httpd.shutdown()
        httpd.server_close()


def _local(base_url: str, **options: Any) -> kmw.Kachelmann:
    transport = kmw.UrllibTransport(proxies={})
    return kmw.Kachelmann(api_key=TEST_KEY, base_url=base_url, transport=transport, **options)


def test_urllib_transport_round_trip(server: str) -> None:
    client = _local(server)
    assert client.tools.astronomy(AT) == {"lat": 1, "lon": 2, "dailyData": []}
    assert client.rate_limit is not None
    assert client.rate_limit.remaining == 5


def test_urllib_transport_times_out(server: str) -> None:
    client = _local(f"{server}/slow", timeout=0.1)
    with pytest.raises(kmw.APITimeoutError, match=r"0\.1 s"):
        client.tools.astronomy(AT)


def test_per_call_timeout_overrides_the_client(server: str) -> None:
    client = _local(f"{server}/slow", timeout=10)
    with pytest.raises(kmw.APITimeoutError):
        client.tools.astronomy(AT, timeout=0.1)
    assert _local(f"{server}/slow", timeout=0.1).tools.astronomy(AT, timeout=0)["lat"] == 1


def test_redirects_are_not_followed(server: str) -> None:
    with pytest.raises(kmw.APIError) as caught:
        _local(f"{server}/redirect").tools.astronomy(AT)
    assert caught.value.status == 302


def test_connection_errors(server: str) -> None:
    client = _local("http://127.0.0.1:9/v02", timeout=2)
    with pytest.raises(kmw.APIConnectionError, match=r"GET http://127\.0\.0\.1:9/v02/tools"):
        client.tools.astronomy(AT)


@pytest.mark.parametrize("value", [-1, float("nan"), "1", True])
def test_invalid_timeouts(value: Any) -> None:
    with pytest.raises(kmw.InvalidArgumentError):
        kmw.Kachelmann(api_key=TEST_KEY, timeout=value)
    client = kmw.Kachelmann(api_key=TEST_KEY, transport=FakeTransport())
    with pytest.raises(kmw.InvalidArgumentError):
        client.tools.astronomy(AT, timeout=value)


# -- packaging ------------------------------------------------------------------------------

_WITHOUT_HTTPX = """
import sys
sys.modules["httpx"] = None  # make `import httpx` fail
import kmw
kmw.Kachelmann(api_key="test-key-not-real")
try:
    kmw.AsyncKachelmann(api_key="test-key-not-real")
except ImportError as error:
    assert "kmw-sdk[async]" in str(error), error
else:
    raise AssertionError("AsyncKachelmann() must fail without httpx")

class Transport:
    async def send(self, request):
        raise NotImplementedError

kmw.AsyncKachelmann(api_key="test-key-not-real", transport=Transport())
print("ok")
"""


def test_import_without_httpx() -> None:
    result = subprocess.run(
        [sys.executable, "-c", _WITHOUT_HTTPX], capture_output=True, text=True, check=False
    )
    assert result.returncode == 0, result.stderr
    assert result.stdout.strip() == "ok"


def test_public_exports() -> None:
    assert kmw.STATION_SEARCH_MAX_RADIUS_KM == 25
    for name in kmw.__all__:
        assert getattr(kmw, name) is not None
