<?php

declare(strict_types=1);

namespace Kmw\Sdk\Tests\Support;

use Psr\Http\Client\ClientExceptionInterface;

final class FakeClientException extends \RuntimeException implements ClientExceptionInterface {}
