<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/** HTTP 404: the resource does not exist (e.g. an unknown weather symbol or photo). */
final class NotFoundException extends ApiException
{
}
