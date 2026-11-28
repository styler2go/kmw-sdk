<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests;

use Kmw\Sdk\Exception\ApiException;
use Kmw\Sdk\Exception\AuthenticationException;
use Kmw\Sdk\Exception\BadRequestException;
use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\InvalidResponseException;
use Kmw\Sdk\Exception\MissingApiKeyException;
use Kmw\Sdk\Exception\NotFoundException;
use Kmw\Sdk\Exception\PermissionDeniedException;
use Kmw\Sdk\Exception\RateLimitException;
use Kmw\Sdk\Exception\ServerException;
use Kmw\Sdk\Exception\TimeoutException;
use Kmw\Sdk\Http\HttpRequest;
use Kmw\Sdk\Http\HttpResponse;
use Kmw\Sdk\Kachelmann;
use Kmw\Sdk\RetryOptions;
use Kmw\Sdk\Tests\Support\Env;
use Kmw\Sdk\Tests\Support\FakeTransport;
use Kmw\Sdk\Units;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the language-neutral cases in `conformance/cases` (see
 * `conformance/README.md`) against the PHP SDK.
 *
 * Results are compared loosely: an expected null also matches a missing key,
 * extra keys are allowed, numbers are compared by value, and an empty array
 * matches both `{}` and `[]`.
 */
final class ConformanceTest extends TestCase
{
    private const DEFAULT_ORIGIN = 'https://api.kachelmannwetter.com';
    private const TEST_KEY = 'test-key-not-real';

    private Env $env;

    protected function setUp(): void
    {
        $this->env = Env::unset('KACHELMANN_API_KEY');
    }

    protected function tearDown(): void
    {
        $this->env->restore();
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function cases(): iterable
    {
        $files = glob(self::root() . '/cases/*.json');
        self::assertNotFalse($files);
        sort($files);
        foreach ($files as $file) {
            foreach (self::list(self::readJson($file)) as $case) {
                $case = self::arr($case);
                yield self::str($case['id']) => [$case];
            }
        }
    }

    /**
     * @param array<array-key, mixed> $case
     */
    #[DataProvider('cases')]
    public function testCase(array $case): void
    {
        $transport = new FakeTransport(...array_map(self::response(...), self::list($case['responses'] ?? [])));
        $call = self::arr($case['call']);
        $expect = self::arr($case['expect']);

        $client = null;
        $result = null;
        $error = null;
        try {
            $client = self::client(self::arr($case['client'] ?? []), $transport);
            $result = self::invoke($client, self::str($call['method']), self::list($call['args'] ?? []));
        } catch (\Throwable $caught) {
            $error = $caught;
        }

        $this->assertRequests(self::list($expect['requests'] ?? []), $transport->requests);

        if (isset($expect['error'])) {
            self::assertNotNull($error, 'expected an error');
            $this->assertError(self::arr($expect['error']), $error);

            return;
        }
        if ($error !== null) {
            throw $error;
        }

        if (isset($expect['rateLimit'])) {
            $want = self::arr($expect['rateLimit']);
            $rateLimit = $client->rateLimit();
            self::assertNotNull($rateLimit, 'rate limit');
            self::assertSame($want['limit'], $rateLimit->limit, 'rateLimit.limit');
            self::assertSame($want['remaining'], $rateLimit->remaining, 'rateLimit.remaining');
        }

        $expected = ($expect['golden'] ?? false) === true
            ? self::readJson(self::root() . '/results/' . self::str($case['id']) . '.json')
            : ($expect['result'] ?? null);
        self::assertLooseEquals($expected, $result, 'result');
    }

    /**
     * @param array<array-key, mixed> $spec
     */
    private static function client(array $spec, FakeTransport $transport): Kachelmann
    {
        $apiKey = \array_key_exists('apiKey', $spec) ? $spec['apiKey'] : self::TEST_KEY;
        $retry = null;
        if (isset($spec['retry'])) {
            $options = self::arr($spec['retry']);
            $retry = new RetryOptions(
                retries: self::int($options['retries'] ?? 0),
                minDelay: self::num($options['minDelay'] ?? 500) / 1000,
                maxDelay: self::num($options['maxDelay'] ?? 10_000) / 1000,
                sleep: static function (float $seconds): void {
                },
            );
        }
        // The cases deliberately pass invalid options (e.g. units "kelvin"), so
        // the constructor is called with untyped values via reflection.
        $client = (new \ReflectionClass(Kachelmann::class))->newInstanceArgs([
            'apiKey' => \is_string($apiKey) ? $apiKey : null,
            'auth' => $spec['auth'] ?? null,
            'units' => $spec['units'] ?? 'metric',
            'baseUrl' => $spec['baseUrl'] ?? Kachelmann::DEFAULT_BASE_URL,
            'timeout' => isset($spec['timeout']) ? self::num($spec['timeout']) / 1000 : Kachelmann::DEFAULT_TIMEOUT,
            'retry' => $retry,
            'headers' => $spec['headers'] ?? [],
            'transport' => $transport,
        ]);
        self::assertInstanceOf(Kachelmann::class, $client);

        return $client;
    }

    /**
     * Calls a method given by its dotted TypeScript name. The last argument
     * becomes named arguments if it is an options object (not a location);
     * `raw: true` selects the `...Raw()` variant.
     *
     * @param list<mixed> $args
     */
    private static function invoke(Kachelmann $client, string $method, array $args): mixed
    {
        $path = explode('.', $method);
        $name = array_pop($path);
        $target = match (implode('.', $path)) {
            '' => $client,
            'units' => Units::class,
            'forecast' => $client->forecast,
            'stations' => $client->stations,
            'tools' => $client->tools,
            'photos' => $client->photos,
            'experimental.climate' => $client->experimental->climate,
            default => self::fail('Unknown method ' . $method),
        };

        $named = [];
        $last = $args === [] ? null : $args[\count($args) - 1];
        if (\is_array($last) && !array_is_list($last) && !\array_key_exists('lat', $last)) {
            array_pop($args);
            foreach ($last as $key => $value) {
                $named[self::str($key)] = $value;
            }
            if (($named['raw'] ?? false) === true) {
                $name .= 'Raw';
            }
            unset($named['raw']);
        }

        $callable = [$target, $name];
        self::assertTrue(\is_callable($callable), 'Unknown method ' . $method);
        $result = $callable(...$args, ...$named);

        return $result instanceof \BackedEnum ? $result->value : $result;
    }

    private static function response(mixed $spec): HttpResponse|\Exception
    {
        $spec = self::arr($spec);
        if (($spec['networkError'] ?? false) === true) {
            return new \RuntimeException('simulated network failure');
        }
        $headers = [];
        foreach (self::arr($spec['headers'] ?? []) as $name => $value) {
            $headers[strtolower((string) $name)] = self::str($value);
        }
        if (isset($spec['text'])) {
            $body = self::str($spec['text']);
        } else {
            $body = isset($spec['fixture'])
                ? self::read(self::root() . '/fixtures/' . self::str($spec['fixture']) . '.json')
                : json_encode($spec['body'] ?? null, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            $headers += ['content-type' => 'application/json'];
        }

        return new HttpResponse(self::int($spec['status'] ?? 200), $headers, $body);
    }

    /**
     * @param list<mixed> $expected
     * @param list<HttpRequest> $actual
     */
    private function assertRequests(array $expected, array $actual): void
    {
        self::assertCount(\count($expected), $actual, 'number of requests');
        foreach ($expected as $index => $want) {
            $want = self::arr($want);
            $request = $actual[$index];
            $url = parse_url($request->url);
            self::assertIsArray($url, 'request URL');
            $origin = ($url['scheme'] ?? '') . '://' . ($url['host'] ?? '') . (isset($url['port']) ? ':' . $url['port'] : '');
            self::assertSame(self::str($want['origin'] ?? self::DEFAULT_ORIGIN), $origin, 'origin');
            self::assertSame(self::str($want['path']), $url['path'] ?? '', 'path');
            self::assertEquals(self::arr($want['query'] ?? []), self::parseQuery($url['query'] ?? ''), 'query');

            $headers = array_change_key_case($request->headers, \CASE_LOWER);
            foreach (self::arr($want['headers'] ?? []) as $name => $value) {
                self::assertSame($value, $headers[strtolower((string) $name)] ?? null, 'header ' . $name);
            }
            foreach (self::list($want['absentHeaders'] ?? []) as $name) {
                self::assertArrayNotHasKey(strtolower(self::str($name)), $headers, 'header ' . self::str($name) . ' must be absent');
            }
        }
    }

    /**
     * @param array<array-key, mixed> $want
     */
    private function assertError(array $want, \Throwable $error): void
    {
        self::assertSame(self::str($want['type']), self::errorType($error), 'error type: ' . $error->getMessage());
        $message = $error->getMessage();
        if (isset($want['status'])) {
            self::assertInstanceOf(ApiException::class, $error);
            self::assertSame($want['status'], $error->getStatus(), 'status');
        }
        foreach (self::list($want['messageContains'] ?? []) as $part) {
            self::assertStringContainsString(self::str($part), $message);
        }
        foreach (self::list($want['messageNotContains'] ?? []) as $part) {
            self::assertStringNotContainsString(self::str($part), $message);
        }
        if (isset($want['problem'])) {
            self::assertInstanceOf(ApiException::class, $error);
            self::assertEquals($want['problem'], $error->getProblem(), 'problem');
        }
        if (isset($want['retryAfter'])) {
            self::assertInstanceOf(RateLimitException::class, $error);
            $expected = new \DateTimeImmutable(self::str($want['retryAfter']));
            self::assertEquals($expected, $error->getRetryAfter(), 'retryAfter');
        }
    }

    private static function errorType(\Throwable $error): string
    {
        return match (true) {
            $error instanceof BadRequestException => 'BadRequest',
            $error instanceof AuthenticationException => 'Authentication',
            $error instanceof PermissionDeniedException => 'PermissionDenied',
            $error instanceof NotFoundException => 'NotFound',
            $error instanceof RateLimitException => 'RateLimit',
            $error instanceof ServerException => 'Server',
            $error instanceof ApiException => 'Api',
            $error instanceof TimeoutException => 'Timeout',
            $error instanceof ConnectionException => 'Connection',
            $error instanceof InvalidResponseException => 'InvalidResponse',
            $error instanceof MissingApiKeyException => 'MissingApiKey',
            $error instanceof InvalidArgumentException => 'InvalidArgument',
            default => \sprintf('unknown (%s: %s)', $error::class, $error->getMessage()),
        };
    }

    private static function assertLooseEquals(mixed $expected, mixed $actual, string $path): void
    {
        if ($expected === null) {
            self::assertNull($actual, $path);

            return;
        }
        if (\is_array($expected)) {
            self::assertIsArray($actual, $path);
            if ($expected === [] || array_is_list($expected)) {
                self::assertTrue(array_is_list($actual), $path . ' must be a list');
                self::assertCount(\count($expected), $actual, $path);
            }
            foreach ($expected as $key => $value) {
                if ($value === null && !\array_key_exists($key, $actual)) {
                    continue;
                }
                self::assertArrayHasKey($key, $actual, $path);
                self::assertLooseEquals($value, $actual[$key], $path . '.' . $key);
            }

            return;
        }
        if (\is_int($expected) || \is_float($expected)) {
            self::assertTrue(\is_int($actual) || \is_float($actual), $path . ' must be a number');
            self::assertSame((float) $expected, (float) $actual, $path);

            return;
        }
        self::assertSame($expected, $actual, $path);
    }

    /**
     * @return array<string, string>
     */
    private static function parseQuery(string $query): array
    {
        $params = [];
        if ($query === '') {
            return $params;
        }
        foreach (explode('&', $query) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $params[rawurldecode($key)] = rawurldecode($value);
        }

        return $params;
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2) . '/conformance';
    }

    private static function read(string $file): string
    {
        $text = file_get_contents($file);
        self::assertIsString($text, 'cannot read ' . $file);

        return $text;
    }

    private static function readJson(string $file): mixed
    {
        return json_decode(self::read($file), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arr(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        self::assertIsArray($value);
        self::assertTrue(array_is_list($value), 'expected a JSON array');

        return $value;
    }

    private static function str(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private static function int(mixed $value): int
    {
        self::assertIsInt($value);

        return $value;
    }

    private static function num(mixed $value): float
    {
        self::assertTrue(\is_int($value) || \is_float($value), 'expected a number');

        return (float) $value;
    }
}
