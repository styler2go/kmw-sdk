<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/** HTTP 5xx: the API had an internal problem. 500, 502, 503 and 504 are retried if retries are enabled. */
final class ServerException extends ApiException
{
}
