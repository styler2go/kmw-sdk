<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * The API answered with 2xx, but the body is not valid JSON or has an
 * unexpected shape.
 */
final class InvalidResponseException extends \RuntimeException implements KachelmannException
{
}
