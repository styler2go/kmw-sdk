<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

use Kmw\Sdk\RateLimit;

/**
 * HTTP 403: your subscription does not cover this request. Typical causes: a
 * location or station outside the API locations set in the account portal
 * (Hobby plans allow two), an endpoint your plan lacks, or a station search
 * radius above 25 km. getProblem() holds the API's explanation; the message
 * contains it too, followed by a hint about these causes.
 */
final class PermissionDeniedException extends ApiException
{
    /** Appended to the message of every PermissionDeniedException. */
    public const HINT = 'Your API key does not cover this request. Keys of some plans (e.g. Hobby, Smart-Home) only work for the API locations set under "Manage API locations" at https://accounts.meteologix.com/subscriptions. Other causes: an endpoint or station outside your plan, or a station search radius above 25 km.';

    public function __construct(
        int $status,
        string $method,
        string $url,
        mixed $body = null,
        ?RateLimit $rateLimit = null,
        ?string $hint = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($status, $method, $url, $body, $rateLimit, $hint ?? self::HINT, $previous);
    }
}
