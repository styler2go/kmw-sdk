<?php

declare(strict_types=1);

namespace Kmw\Sdk\Resource;

/**
 * **Experimental** endpoints: `$client->experimental`.
 *
 * Everything here is undocumented by the API provider and may change or
 * disappear without notice, also in minor releases of this SDK.
 */
final readonly class Experimental
{
    /**
     * @internal Use `$client->experimental`.
     */
    public function __construct(
        /** Climate time series, see ClimateResource. */
        public ClimateResource $climate,
    ) {
    }
}
