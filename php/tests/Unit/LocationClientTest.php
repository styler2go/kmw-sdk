<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Unit;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Http\HttpResponse;
use Kmw\Sdk\Kachelmann;
use Kmw\Sdk\LocationClient;
use Kmw\Sdk\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocationClientTest extends TestCase
{
    private const LOCATION = ['lat' => 12.5, 'lon' => -30.25];

    /**
     * @return iterable<string, array{string, \Closure(Kachelmann): mixed, \Closure(LocationClient): mixed}>
     */
    public static function pairs(): iterable
    {
        $at = self::LOCATION;
        yield 'current' => ['current', static fn(Kachelmann $c) => $c->current($at, 'imperial'), static fn(LocationClient $p) => $p->current('imperial')];
        yield 'currentRaw' => ['current', static fn(Kachelmann $c) => $c->currentRaw($at), static fn(LocationClient $p) => $p->currentRaw()];
        yield 'standard' => ['forecast-standard', static fn(Kachelmann $c) => $c->forecast->standard($at, '3h'), static fn(LocationClient $p) => $p->forecast->standard('3h')];
        yield 'advancedRaw' => ['forecast-standard', static fn(Kachelmann $c) => $c->forecast->advancedRaw($at, '1h'), static fn(LocationClient $p) => $p->forecast->advancedRaw('1h')];
        yield 'threeDay' => ['forecast-3day', static fn(Kachelmann $c) => $c->forecast->threeDay($at, minDays: 2), static fn(LocationClient $p) => $p->forecast->threeDay(minDays: 2)];
        yield 'trend14Days' => ['forecast-trend14days', static fn(Kachelmann $c) => $c->forecast->trend14Days($at), static fn(LocationClient $p) => $p->forecast->trend14Days()];
        yield 'search' => ['station-search', static fn(Kachelmann $c) => $c->stations->search($at, 10), static fn(LocationClient $p) => $p->stations->search(10)];
        yield 'astronomy' => ['astronomy', static fn(Kachelmann $c) => $c->tools->astronomy($at), static fn(LocationClient $p) => $p->tools->astronomy()];
    }

    /**
     * @param \Closure(Kachelmann): mixed $direct
     * @param \Closure(LocationClient): mixed $bound
     */
    #[DataProvider('pairs')]
    public function testSendsTheSameRequestAndReturnsTheSameValue(string $fixture, \Closure $direct, \Closure $bound): void
    {
        $body = (string) file_get_contents(__DIR__ . "/../../../conformance/fixtures/{$fixture}.json");
        $a = new FakeTransport(new HttpResponse(200, ["content-type" => "application/json"], $body));
        $b = new FakeTransport(new HttpResponse(200, ["content-type" => "application/json"], $body));
        $expected = $direct(new Kachelmann(apiKey: 'test-key-not-real', transport: $a));
        $actual = $bound((new Kachelmann(apiKey: 'test-key-not-real', transport: $b))->location(self::LOCATION));

        self::assertSame($a->lastRequest()->url, $b->lastRequest()->url);
        self::assertEquals($expected, $actual);
    }

    public function testValidatesImmediatelyAndAcceptsLng(): void
    {
        $transport = new FakeTransport();
        $client = new Kachelmann(apiKey: 'test-key-not-real', transport: $transport);

        self::assertSame(['lat' => 52.52, 'lon' => 13.41], $client->location(['lat' => 52.52, 'lng' => 13.41])->coordinates->toArray());
        try {
            $client->location(['lat' => 91, 'lon' => 0]);
            self::fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException) {
            self::assertSame([], $transport->requests);
        }
    }
}
