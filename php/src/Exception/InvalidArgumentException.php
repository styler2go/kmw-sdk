<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * An argument or client option is invalid (coordinates out of range, unknown
 * time steps, malformed credentials, ...). Always thrown before any request
 * is sent. Messages never contain credentials.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements KachelmannException
{
}
