<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\BasicAuth;
use Kmw\Sdk\BearerAuth;
use Kmw\Sdk\Exception\AuthenticationException;
use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Exception\MissingApiKeyException;
use Kmw\Sdk\Exception\PermissionDeniedException;
use Kmw\Sdk\Exception\RateLimitException;
use Kmw\Sdk\Exception\ServerException;
use Kmw\Sdk\Exception\TimeoutException;
use Kmw\Sdk\Http\HttpResponse;
use Kmw\Sdk\Kachelmann;
use Kmw\Sdk\Location;
use Kmw\Sdk\RetryOptions;
use Kmw\Sdk\Tests\Support\Env;
use Kmw\Sdk\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private const KEY = 'test-key-not-real';
    private const LATEST = ['stationId' => 'X', 'name' => 'Test', 'lat' => '1', 'lon' => '2', 'ele' => '3', 'data' => []];

    private Env $env;

    protected function setUp(): void
    {
        $this->env = Env::unset('KACHELMANN_API_KEY');
    }

    protected function tearDown(): void
    {
        $this->env->restore();
    }

    public function testFallsBackToTheEnvironmentVariable(): void
    {
        $env = Env::set('KACHELMANN_API_KEY', ' env-key-not-real ');
        try {
            $transport = new FakeTransport(FakeTransport::json(self::LATEST));
            (new Kachelmann(transport: $transport))->stations->latest('X');
            self::assertSame('env-key-not-real', $transport->lastRequest()->headers['X-API-Key'] ?? null);
        } finally {
            $env->restore();
        }
    }

    public function testExplicitKeyWinsOverTheEnvironment(): void
    {
        $env = Env::set('KACHELMANN_API_KEY', 'env-key-not-real');
        try {
            $transport = new FakeTransport(FakeTransport::json(self::LATEST));
            (new Kachelmann(apiKey: self::KEY, transport: $transport))->stations->latest('X');
            self::assertSame(self::KEY, $transport->lastRequest()->headers['X-API-Key'] ?? null);
        } finally {
            $env->restore();
        }
    }

    public function testEnterpriseAuthIgnoresTheEnvironment(): void
    {
        $env = Env::set('KACHELMANN_API_KEY', 'env-key-not-real');
        try {
            $transport = new FakeTransport(FakeTransport::json(self::LATEST));
            (new Kachelmann(auth: new BearerAuth('token-not-real'), transport: $transport))->stations->latest('X');
            $headers = $transport->lastRequest()->headers;
            self::assertSame('Bearer token-not-real', $headers['Authorization'] ?? null);
            self::assertArrayNotHasKey('X-API-Key', $headers);
        } finally {
            $env->restore();
        }
    }

    public function testBasicAuthHeader(): void
    {
        $transport = new FakeTransport(FakeTransport::json(self::LATEST));
        (new Kachelmann(auth: new BasicAuth('user', 'pass-not-real'), transport: $transport))->stations->latest('X');

        self::assertSame('Basic ' . base64_encode('user:pass-not-real'), $transport->lastRequest()->headers['Authorization'] ?? null);
    }

    public function testMissingKeyFailsWithoutARequest(): void
    {
        $transport = new FakeTransport();
        $client = new Kachelmann(transport: $transport);

        try {
            $client->stations->latest('X');
            self::fail('expected a MissingApiKeyException');
        } catch (MissingApiKeyException $e) {
            self::assertStringContainsString('KACHELMANN_API_KEY', $e->getMessage());
        }
        self::assertSame([], $transport->requests);
    }

    public function testPublicEndpointsWorkWithoutAKey(): void
    {
        $transport = new FakeTransport(
            new HttpResponse(200, ['content-type' => 'image/svg+xml'], '<svg/>'),
            FakeTransport::json(['status' => 'success', 'counts' => ['2026-01-01' => 3]]),
        );
        $client = new Kachelmann(transport: $transport);

        self::assertSame('<svg/>', $client->tools->weatherSymbol('sunshine'));
        self::assertSame(['2026-01-01' => 3], $client->photos->counts());
    }

    public function testPhotosNeverSendCredentials(): void
    {
        $transport = new FakeTransport(FakeTransport::json(['status' => 'success', 'counts' => []]));
        (new Kachelmann(apiKey: self::KEY, transport: $transport))->photos->counts();

        self::assertArrayNotHasKey('X-API-Key', $transport->lastRequest()->headers);
    }

    public function testCustomHeadersCannotOverrideCredentials(): void
    {
        $transport = new FakeTransport(FakeTransport::json(self::LATEST));
        $client = new Kachelmann(
            apiKey: self::KEY,
            headers: ['x-api-key' => 'other', 'AUTHORIZATION' => 'Bearer other', 'Accept' => 'text/html', 'User-Agent' => 'my-app/1.0'],
            transport: $transport,
        );
        $client->stations->latest('X');

        $headers = $transport->lastRequest()->headers;
        self::assertSame(['User-Agent' => 'my-app/1.0', 'Accept' => 'application/json', 'X-API-Key' => self::KEY], $headers);
    }

    public function testLocationValueObjectAndLng(): void
    {
        $transport = new FakeTransport(
            FakeTransport::json(['data' => []]),
            FakeTransport::json(['data' => []]),
        );
        $client = new Kachelmann(apiKey: self::KEY, transport: $transport);

        $client->current(new Location(52.52, 13.405));
        self::assertStringEndsWith('/current/52.52/13.405?units=metric', $transport->requests[0]->url);

        $client->current(['lat' => -33.9, 'lng' => 18.42], units: 'imperial');
        self::assertStringEndsWith('/current/-33.9/18.42?units=imperial', $transport->requests[1]->url);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'negative timeout' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, timeout: -1), 'timeout must be a non-negative number'];
        yield 'infinite timeout' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, timeout: \INF), 'timeout must be a non-negative number'];
        yield 'base URL scheme' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, baseUrl: 'ftp://example.invalid'), 'baseUrl'];
        yield 'base URL query' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, baseUrl: 'https://example.invalid/?a=1'), 'baseUrl'];
        yield 'header name' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, headers: ['Bad Header' => 'x']), 'Invalid header name'];
        yield 'header value' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, headers: ['X-Test' => "a\r\nb"]), 'X-Test'];
        yield 'key and auth' => [static fn(): Kachelmann => new Kachelmann(apiKey: self::KEY, auth: new BearerAuth('t')), 'not both'];
        yield 'key with line break' => [static fn(): Kachelmann => new Kachelmann(apiKey: "a\nb"), 'line breaks'];
        yield 'lat out of range' => [static fn(): Location => new Location(91, 0), 'lat must be a number between -90 and 90'];
        yield 'lon and lng differ' => [static fn(): Location => Location::from(['lat' => 1, 'lon' => 2, 'lng' => 3]), 'both lon'];
    }

    /**
     * @param \Closure(): mixed $create
     */
    #[DataProvider('invalidOptions')]
    public function testInvalidOptionsThrowImmediately(\Closure $create, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $create();
    }

    public function testSecretsDoNotLeakIntoMessagesOrDumps(): void
    {
        $secret = 'super-secret-not-real';
        try {
            new Kachelmann(auth: ['type' => 'basic', 'username' => 'a:b', 'password' => $secret]);
            self::fail('expected an exception');
        } catch (InvalidArgumentException $e) {
            self::assertStringNotContainsString($secret, $e->getMessage());
            self::assertStringNotContainsString($secret, $e->getTraceAsString());
        }

        $transport = new FakeTransport(FakeTransport::json(['title' => 'Unauthorized'], 401));
        $client = new Kachelmann(apiKey: $secret, transport: $transport);
        ob_start();
        var_dump($client);
        print_r($client);
        $dump = (string) ob_get_clean();
        self::assertStringNotContainsString($secret, $dump);

        try {
            $client->stations->latest('X');
            self::fail('expected an AuthenticationException');
        } catch (AuthenticationException $e) {
            self::assertStringNotContainsString($secret, $e->getMessage());
            self::assertStringNotContainsString($secret, print_r($e, true));
        }
        self::assertStringNotContainsString($secret, print_r($transport->lastRequest(), true));
    }

    public function testErrorMessageFormatAndPermissionHint(): void
    {
        $transport = new FakeTransport(FakeTransport::json(['title' => 'Forbidden', 'detail' => 'Location not allowed'], 403));
        try {
            (new Kachelmann(apiKey: self::KEY, transport: $transport))->stations->latest('X');
            self::fail('expected a PermissionDeniedException');
        } catch (PermissionDeniedException $e) {
            self::assertSame(
                'GET https://api.kachelmannwetter.com/v02/station/X/observations/latest failed with HTTP 403 (Forbidden: Location not allowed). '
                . PermissionDeniedException::HINT,
                $e->getMessage(),
            );
            self::assertInstanceOf(KachelmannException::class, $e);
        }
    }

    public function testRetriesTransientErrorsWithTheInjectedSleep(): void
    {
        $sleeps = [];
        $transport = new FakeTransport(
            new \RuntimeException('connection reset'),
            FakeTransport::json(['title' => 'Bad Gateway'], 502),
            FakeTransport::json(self::LATEST),
        );
        $client = new Kachelmann(
            apiKey: self::KEY,
            retry: new RetryOptions(retries: 2, minDelay: 0.1, maxDelay: 1.0, sleep: static function (float $s) use (&$sleeps): void {
                $sleeps[] = $s;
            }),
            transport: $transport,
        );

        self::assertSame('X', $client->stations->latest('X')['stationId']);
        self::assertCount(3, $transport->requests);
        self::assertCount(2, $sleeps);
        self::assertGreaterThanOrEqual(0.05, $sleeps[0]);
        self::assertLessThanOrEqual(0.1, $sleeps[0]);
        self::assertGreaterThanOrEqual(0.1, $sleeps[1]);
        self::assertLessThanOrEqual(0.2, $sleeps[1]);
    }

    public function testGivesUpAfterTheConfiguredRetries(): void
    {
        $transport = new FakeTransport(
            FakeTransport::json(['title' => 'Unavailable'], 503),
            FakeTransport::json(['title' => 'Unavailable'], 503),
        );
        $client = new Kachelmann(apiKey: self::KEY, retry: new RetryOptions(retries: 1, sleep: static function (float $s): void {}), transport: $transport);

        $this->expectException(ServerException::class);
        try {
            $client->stations->latest('X');
        } finally {
            self::assertCount(2, $transport->requests);
        }
    }

    public function testNoRetriesByDefault(): void
    {
        $transport = new FakeTransport(new \RuntimeException('connection reset'));
        $client = new Kachelmann(apiKey: self::KEY, transport: $transport);

        try {
            $client->stations->latest('X');
            self::fail('expected a ConnectionException');
        } catch (ConnectionException $e) {
            self::assertSame('GET https://api.kachelmannwetter.com/v02/station/X/observations/latest failed: connection reset', $e->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
        }
        self::assertCount(1, $transport->requests);
    }

    public function testHonoursRetryAfter(): void
    {
        $sleeps = [];
        $retryAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('+2 seconds')->format(\DATE_ATOM);
        $transport = new FakeTransport(
            FakeTransport::json(['title' => 'Too Many Requests'], 429, ['x-ratelimit-retry-after' => $retryAt, 'x-ratelimit-remaining' => '0']),
            FakeTransport::json(self::LATEST, 200, ['x-ratelimit-remaining' => '99']),
        );
        $client = new Kachelmann(apiKey: self::KEY, retry: new RetryOptions(retries: 1, sleep: static function (float $s) use (&$sleeps): void {
            $sleeps[] = $s;
        }), transport: $transport);

        $client->stations->latest('X');

        self::assertCount(1, $sleeps);
        self::assertGreaterThan(0.5, $sleeps[0]);
        self::assertLessThanOrEqual(2.0, $sleeps[0]);
        self::assertSame(99, $client->rateLimit()?->remaining);
    }

    public function testRateLimitErrorExposesRetryAfter(): void
    {
        $transport = new FakeTransport(
            FakeTransport::json(['title' => 'Too Many Requests'], 429, ['x-ratelimit-retry-after' => '2026-01-01T00:00:00Z', 'x-ratelimit-remaining' => '0']),
        );
        $client = new Kachelmann(apiKey: self::KEY, transport: $transport);

        try {
            $client->stations->latest('X');
            self::fail('expected a RateLimitException');
        } catch (RateLimitException $e) {
            self::assertEquals(new \DateTimeImmutable('2026-01-01T00:00:00Z'), $e->getRetryAfter());
            self::assertSame(0, $e->getRateLimit()?->remaining);
        }
        self::assertSame(0, $client->rateLimit()?->remaining);
    }

    public function testTimeoutsArePassedToTheTransport(): void
    {
        $transport = new FakeTransport(FakeTransport::json(self::LATEST), FakeTransport::json(self::LATEST));
        $client = new Kachelmann(apiKey: self::KEY, timeout: 2.5, transport: $transport);

        $client->stations->latest('X');
        $client->stations->latest('X', timeout: 0.75);

        self::assertSame(2.5, $transport->requests[0]->timeout);
        self::assertSame(0.75, $transport->requests[1]->timeout);
    }

    public function testTransportTimeoutsAreRetried(): void
    {
        $url = 'https://api.kachelmannwetter.com/v02/station/X/observations/latest';
        $transport = new FakeTransport(new TimeoutException(1.0, $url), FakeTransport::json(self::LATEST));
        $client = new Kachelmann(apiKey: self::KEY, retry: new RetryOptions(retries: 1, sleep: static function (float $s): void {}), transport: $transport);

        self::assertSame('X', $client->stations->latest('X')['stationId']);
        self::assertCount(2, $transport->requests);
    }

    public function testWeatherSymbolUrlAndRawResponses(): void
    {
        $transport = new FakeTransport(FakeTransport::json(['stationId' => 'X', 'lat' => '1.5', 'data' => []]));
        $client = new Kachelmann(apiKey: self::KEY, baseUrl: 'https://proxy.example.invalid/kmw/', transport: $transport);

        self::assertSame('https://proxy.example.invalid/kmw/tools/weatherSymbol/sunshine.svg', $client->tools->weatherSymbolUrl('sunshine'));
        self::assertSame(['stationId' => 'X', 'lat' => '1.5', 'data' => []], $client->stations->latestRaw('X'));
    }
}
