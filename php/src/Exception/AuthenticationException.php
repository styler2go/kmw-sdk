<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/** HTTP 401: the API key (or enterprise credentials) is missing or wrong. */
final class AuthenticationException extends ApiException
{
}
