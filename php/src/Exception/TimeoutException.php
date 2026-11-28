<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * The request did not complete within the configured timeout. Retried if
 * retries are enabled.
 */
final class TimeoutException extends \RuntimeException implements KachelmannException
{
    /**
     * @param float $timeout The timeout that elapsed, in seconds
     * @param string $url Request URL (without credentials)
     */
    public function __construct(
        private readonly float $timeout,
        private readonly string $url,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            \sprintf('GET %s timed out after %s s', $url, self::seconds($timeout)),
            0,
            $previous,
        );
    }

    /** The timeout that elapsed, in seconds. */
    public function getTimeout(): float
    {
        return $this->timeout;
    }

    /** Request URL (without credentials). */
    public function getUrl(): string
    {
        return $this->url;
    }

    private static function seconds(float $value): string
    {
        $text = rtrim(rtrim(\sprintf('%.3F', $value), '0'), '.');

        return $text === '' || $text === '-0' ? '0' : $text;
    }
}
