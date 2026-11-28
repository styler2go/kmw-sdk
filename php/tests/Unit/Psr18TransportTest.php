<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\Exception\ConnectionException;
use Kmw\Sdk\Exception\ServerException;
use Kmw\Sdk\Http\HttpRequest;
use Kmw\Sdk\Http\Psr18Transport;
use Kmw\Sdk\Kachelmann;
use Kmw\Sdk\Tests\Support\Env;
use Kmw\Sdk\Tests\Support\FakeClientException;
use Kmw\Sdk\Tests\Support\RecordingPsr18Client;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class Psr18TransportTest extends TestCase
{
    private Env $env;

    protected function setUp(): void
    {
        $this->env = Env::unset('KACHELMANN_API_KEY');
    }

    protected function tearDown(): void
    {
        $this->env->restore();
    }

    public function testSendsTheRequestAndConvertsTheResponse(): void
    {
        $client = new RecordingPsr18Client(new Response(200, ['X-RateLimit-Remaining' => '5', 'Content-Type' => 'text/plain'], 'hello'));
        $transport = new Psr18Transport($client, new Psr17Factory());

        $response = $transport->send(new HttpRequest('GET', 'https://example.invalid/a?b=1', ['Accept' => 'text/plain', 'X-API-Key' => 'k'], 5.0));

        self::assertSame(200, $response->status);
        self::assertSame('hello', $response->body);
        self::assertSame('5', $response->header('x-ratelimit-remaining'));
        self::assertNotNull($client->request);
        self::assertSame('GET', $client->request->getMethod());
        self::assertSame('https://example.invalid/a?b=1', (string) $client->request->getUri());
        self::assertSame('k', $client->request->getHeaderLine('x-api-key'));
        self::assertSame('text/plain', $client->request->getHeaderLine('accept'));
    }

    public function testClientExceptionsBecomeConnectionExceptions(): void
    {
        $transport = new Psr18Transport(new RecordingPsr18Client(new FakeClientException('connection refused')), new Psr17Factory());

        try {
            $transport->send(new HttpRequest('GET', 'https://example.invalid/x', [], 5.0));
            self::fail('expected a ConnectionException');
        } catch (ConnectionException $e) {
            self::assertSame('GET https://example.invalid/x failed: connection refused', $e->getMessage());
            self::assertInstanceOf(FakeClientException::class, $e->getPrevious());
        }
    }

    public function testWorksWithTheClient(): void
    {
        $psr = new RecordingPsr18Client(
            new Response(503, ['Content-Type' => 'application/json'], '{"title":"Unavailable"}'),
        );
        $client = new Kachelmann(apiKey: 'test-key-not-real', transport: new Psr18Transport($psr, new Psr17Factory()));

        try {
            $client->stations->latest('ABC');
            self::fail('expected a ServerException');
        } catch (ServerException $e) {
            self::assertSame(503, $e->getStatus());
            self::assertStringContainsString('(Unavailable)', $e->getMessage());
        }
        self::assertNotNull($psr->request);
        self::assertSame('test-key-not-real', $psr->request->getHeaderLine('X-API-Key'));
    }
}
