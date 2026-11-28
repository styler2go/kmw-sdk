<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * The request failed before a response arrived (DNS, TCP, TLS, ...). See
 * getPrevious() for the underlying error. Retried if retries are enabled.
 */
final class ConnectionException extends \RuntimeException implements KachelmannException
{
}
