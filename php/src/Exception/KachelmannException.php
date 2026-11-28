<?php

declare(strict_types=1);

namespace Kmw\Sdk\Exception;

/**
 * Implemented by every exception this SDK throws. Catch it to handle all SDK
 * failures at once.
 */
interface KachelmannException extends \Throwable
{
}
