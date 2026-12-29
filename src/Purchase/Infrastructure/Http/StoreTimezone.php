<?php

declare(strict_types=1);

namespace App\Purchase\Infrastructure\Http;

/**
 * Timezone assumed for dates received without an explicit offset.
 */
final class StoreTimezone
{
    private const NAME = 'America/Sao_Paulo';

    public static function get(): \DateTimeZone
    {
        return new \DateTimeZone(self::NAME);
    }
}
