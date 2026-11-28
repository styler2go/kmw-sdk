<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\NotFoundException;
use Kmw\Sdk\Exception\TimeoutException;
use Kmw\Sdk\Http\CurlTransport;
use Kmw\Sdk\Http\HttpRequest;
use Kmw\Sdk\Kachelmann;
use Kmw\Sdk\Tests\Support\Env;
use PHPUnit\Framework\TestCase;

/**
 * Tests the curl transport against the built-in PHP web server on localhost.
 */
final class CurlTransportTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $baseUrl = '';

    private Env $env;

    public static function setUpBeforeClass(): void
    {
        $port = self::freePort();
        $command = [\PHP_BINARY, '-S', '127.0.0.1:' . $port, \dirname(__DIR__) . '/Support/router.php'];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!\is_resource($process)) {
            self::markTestSkipped('cannot start the built-in PHP web server');
        }
        self::$server = $process;
        self::$baseUrl = 'http://127.0.0.1:' . $port;

        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if (\is_resource($socket)) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
        self::markTestSkipped('the built-in PHP web server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
    }

    protected function setUp(): void
    {
        $this->env = Env::unset('KACHELMANN_API_KEY');
    }

    protected function tearDown(): void
    {
        $this->env->restore();
    }

    public function testReturnsStatusHeadersAndBody(): void
    {
        $response = (new CurlTransport())->send($this->request('/json?a=1'));

        self::assertSame(200, $response->status);
        self::assertSame('99', $response->header('X-RateLimit-Remaining'));
        self::assertStringStartsWith('application/json', (string) $response->header('content-type'));
        self::assertSame(['ok' => true, 'query' => ['a' => '1']], json_decode($response->body, true));
    }

    public function testSendsHeaders(): void
    {
        $response = (new CurlTransport())->send($this->request('/echo-headers', ['X-API-Key' => 'test-key-not-real', 'X-Custom' => 'yes']));

        $headers = json_decode($response->body, true);
        self::assertIsArray($headers);
        self::assertSame('test-key-not-real', $headers['x-api-key'] ?? null);
        self::assertSame('yes', $headers['x-custom'] ?? null);
    }

    public function testDoesNotFollowRedirects(): void
    {
        $response = (new CurlTransport())->send($this->request('/redirect'));

        self::assertSame(302, $response->status);
        self::assertSame('/json', $response->header('location'));
    }

    public function testReturnsErrorResponses(): void
    {
        $response = (new CurlTransport())->send($this->request('/error'));

        self::assertSame(404, $response->status);
    }

    public function testMapsTimeouts(): void
    {
        $started = microtime(true);
        try {
            (new CurlTransport())->send($this->request('/slow', timeout: 0.2));
            self::fail('expected a TimeoutException');
        } catch (TimeoutException $e) {
            self::assertSame(0.2, $e->getTimeout());
            self::assertSame(self::$baseUrl . '/slow', $e->getUrl());
        }
        self::assertLessThan(1.4, microtime(true) - $started);
    }

    public function testMapsConnectionFailures(): void
    {
        $port = self::freePort();
        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('GET http://127.0.0.1:' . $port . '/ failed: ');

        (new CurlTransport())->send(new HttpRequest('GET', 'http://127.0.0.1:' . $port . '/', [], 2.0));
    }

    public function testRefusesOtherProtocols(): void
    {
        $this->expectException(ConnectionException::class);

        (new CurlTransport())->send(new HttpRequest('GET', 'file:///etc/hostname', [], 2.0));
    }

    public function testEndToEndThroughTheClient(): void
    {
        $client = new Kachelmann(apiKey: 'test-key-not-real', baseUrl: self::$baseUrl . '/api');

        $latest = $client->stations->latest('ABC123');

        self::assertSame('ABC123', $latest['stationId']);
        self::assertSame(50.5, $latest['lat']);
        self::assertSame(3.5, $latest['data']['temp']['value'] ?? null);
        self::assertTrue($latest['apiKeySeen'] ?? null);
        self::assertSame(42, $client->rateLimit()?->remaining);

        $this->expectException(NotFoundException::class);
        $client->stations->latest('unknown');
    }

    public function testClientTimeout(): void
    {
        $client = new Kachelmann(apiKey: 'test-key-not-real', baseUrl: self::$baseUrl . '/slow', timeout: 0.2);

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('timed out after 0.2');
        $client->stations->latest('x');
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(string $path, array $headers = [], float $timeout = 5.0): HttpRequest
    {
        return new HttpRequest('GET', self::$baseUrl . $path, $headers, $timeout);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($socket, $errstr ?? 'cannot open a socket');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        self::assertIsString($name);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
