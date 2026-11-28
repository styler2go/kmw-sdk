<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * A request needs an API key, but none was configured (neither `apiKey`, the
 * `KACHELMANN_API_KEY` environment variable nor enterprise `auth`). Thrown
 * before any network traffic.
 */
final class MissingApiKeyException extends \RuntimeException implements KachelmannException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(
            'No API key configured. Pass `apiKey` to `new Kachelmann()` or set the KACHELMANN_API_KEY environment variable.',
            0,
            $previous,
        );
    }
}
