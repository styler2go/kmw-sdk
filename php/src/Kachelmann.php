<?php

declare(strict_types=1);

namespace Kmw\Sdk;

use Kmw\Sdk\Exception\InvalidArgumentException;
use Kmw\Sdk\Exception\KachelmannException;
use Kmw\Sdk\Http\CurlTransport;
use Kmw\Sdk\Http\Transport;
use Kmw\Sdk\Internal\Args;
use Kmw\Sdk\Internal\Credentials;
use Kmw\Sdk\Internal\HttpClient;
use Kmw\Sdk\Internal\Json;
use Kmw\Sdk\Resource\ClimateResource;
use Kmw\Sdk\Resource\Experimental;
use Kmw\Sdk\Resource\ForecastResource;
use Kmw\Sdk\Resource\PhotosResource;
use Kmw\Sdk\Resource\StationsResource;
use Kmw\Sdk\Resource\ToolsResource;

/**
 * Client for the Kachelmannwetter API v02.
 *
 * ```php
 * $client = new Kachelmann(); // reads the KACHELMANN_API_KEY environment variable
 * $forecast = $client->forecast->standard(['lat' => 52.52, 'lon' => 13.41], '1h');
 * ```
 *
 * Every method throws a KachelmannException on failure: ApiException
 * subclasses for HTTP errors, TimeoutException, ConnectionException,
 * InvalidResponseException, MissingApiKeyException, or InvalidArgumentException
 * for invalid arguments (before any request is sent).
 *
 * @phpstan-import-type CurrentWeather from Shapes
 */
final class Kachelmann
{
    public const DEFAULT_BASE_URL = 'https://api.kachelmannwetter.com/v02';

    /** Default per-attempt timeout in seconds. */
    public const DEFAULT_TIMEOUT = 10.0;

    /** Point forecasts. */
    public readonly ForecastResource $forecast;

    /** Weather stations and their measurements (always metric, wind in knots). */
    public readonly StationsResource $stations;

    /** Astronomy and weather symbols. */
    public readonly ToolsResource $tools;

    /** Undocumented endpoints that may change without notice. */
    public readonly Experimental $experimental;

    /** Experimental community weather photos (public, no credentials sent). */
    public readonly PhotosResource $photos;

    private readonly HttpClient $http;

    /** @var 'metric'|'imperial' */
    private readonly string $units;

    /**
     * @param string|null $apiKey API key, sent as `X-API-Key`. Default: the
     *                            `KACHELMANN_API_KEY` environment variable. Endpoints that need a key
     *                            throw MissingApiKeyException if there is none.
     * @param BasicAuth|BearerAuth|array{type: 'basic', username: string, password: string}|array{type: 'bearer', token: string}|null $auth
     *                            Enterprise only: HTTP Basic or Bearer authentication instead of an API key
     * @param 'metric'|'imperial' $units Default system of units for forecasts and current weather
     * @param string $baseUrl API base URL, e.g. for a proxy
     * @param float $timeout Per-attempt timeout in seconds; 0 disables the timeout
     * @param int|RetryOptions|null $retry Number of retries, or RetryOptions. Default: no retries
     * @param array<string, string> $headers Extra request headers. `X-API-Key`, `Authorization`
     *                                       and `Accept` cannot be overridden.
     * @param Transport|null $transport HTTP transport. Default: CurlTransport. Use
     *                                  Psr18Transport for a PSR-18 client.
     *
     * @throws InvalidArgumentException if an option is invalid
     */
    public function __construct(
        #[\SensitiveParameter]
        ?string $apiKey = null,
        #[\SensitiveParameter]
        BasicAuth|BearerAuth|array|null $auth = null,
        string $units = 'metric',
        string $baseUrl = self::DEFAULT_BASE_URL,
        float $timeout = self::DEFAULT_TIMEOUT,
        int|RetryOptions|null $retry = null,
        array $headers = [],
        ?Transport $transport = null,
    ) {
        $this->units = Args::units($units);
        if (!is_finite($timeout) || $timeout < 0) {
            throw new InvalidArgumentException('timeout must be a non-negative number');
        }
        $this->http = new HttpClient(
            transport: $transport ?? new CurlTransport(),
            credentials: Credentials::resolve($apiKey, $auth),
            baseUrl: self::baseUrl($baseUrl),
            timeout: $timeout,
            retry: $retry instanceof RetryOptions ? $retry : new RetryOptions(retries: $retry ?? 0),
            headers: self::headers($headers),
        );
        $this->forecast = new ForecastResource($this->http, $this->units);
        $this->stations = new StationsResource($this->http);
        $this->tools = new ToolsResource($this->http);
        $this->experimental = new Experimental(new ClimateResource($this->http));
        $this->photos = new PhotosResource($this->http);
    }

    /**
     * Rate-limit headers of the most recent response, or null if the API has
     * not sent any yet.
     */
    public function rateLimit(): ?RateLimit
    {
        return $this->http->rateLimit();
    }

    /**
     * Every location-based endpoint for one fixed location, so it is passed
     * once instead of on every call. Validates the location immediately.
     *
     * ```php
     * $berlin = $client->location(['lat' => 52.52, 'lon' => 13.41]);
     * $current = $berlin->current();
     * $days = $berlin->forecast->threeDay();
     * ```
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     *
     * @throws InvalidArgumentException if the coordinates are missing or out of range
     */
    public function location(Location|array $location): LocationClient
    {
        return new LocationClient($this, Location::from($location));
    }

    /**
     * Current weather at a location, combined from nearby stations, analyses
     * and forecasts. `data` is keyed by parameter name; units are those of the
     * forecast parameters with the same name.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param 'metric'|'imperial'|null $units Overrides the client's units for this call
     * @param float|null $timeout Per-attempt timeout in seconds
     *
     * @return CurrentWeather
     *
     * @throws KachelmannException
     */
    public function current(Location|array $location, ?string $units = null, ?float $timeout = null): array
    {
        $units = $units === null ? $this->units : Args::units($units);
        $raw = Json::expectObject($this->fetchCurrent($location, $units, $timeout), 'current weather');
        $data = [];
        foreach (Json::toRecordByName($raw['data'] ?? null) as $name => $value) {
            $value = Json::obj($value);
            $value['value'] ??= null;
            if (\is_array($value['station'] ?? null)) {
                $value['station'] = Json::stationCoordinates($value['station']);
            }
            $data[$name] = $value;
        }
        $result = array_replace($raw, ['systemOfUnits' => $raw['systemOfUnits'] ?? $units, 'data' => $data]);

        // Trust boundary: the API's documented shape, normalized above (mirrors the TypeScript SDK's casts).
        /** @var CurrentWeather $result */
        return $result;
    }

    /**
     * Like current(), but returns the decoded response without normalization.
     *
     * @param Location|array{lat: int|float, lon?: int|float, lng?: int|float} $location
     * @param 'metric'|'imperial'|null $units
     *
     * @throws KachelmannException
     */
    public function currentRaw(Location|array $location, ?string $units = null, ?float $timeout = null): mixed
    {
        return $this->fetchCurrent($location, $units === null ? $this->units : Args::units($units), $timeout);
    }

    /**
     * @param Location|array<array-key, mixed> $location
     *
     * @throws KachelmannException
     */
    private function fetchCurrent(Location|array $location, string $units, ?float $timeout): mixed
    {
        return $this->http->getJson('/current' . Args::coordinatesPath($location), ['units' => $units], timeout: $timeout);
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function baseUrl(string $baseUrl): string
    {
        $url = rtrim(trim($baseUrl), '/');
        $parts = parse_url($url);
        $scheme = \is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        if (
            !\is_array($parts)
            || !\in_array($scheme, ['http', 'https'], true)
            || ($parts['host'] ?? '') === ''
            || isset($parts['query'])
            || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1
        ) {
            throw new InvalidArgumentException('baseUrl must be an absolute http or https URL without query or fragment');
        }

        return $url;
    }

    /**
     * @param array<array-key, mixed> $headers
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException
     */
    private static function headers(array $headers): array
    {
        $valid = [];
        foreach ($headers as $name => $value) {
            if (!\is_string($name) || preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D', $name) !== 1) {
                throw new InvalidArgumentException(\sprintf('Invalid header name: %s', \is_string($name) ? $name : (string) $name));
            }
            if (!\is_string($value) || preg_match('/[\r\n\x00]/', $value) === 1) {
                throw new InvalidArgumentException(\sprintf('Header %s must be a string without line breaks', $name));
            }
            $valid[$name] = $value;
        }

        return $valid;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['units' => $this->units, 'http' => $this->http];
    }
}
