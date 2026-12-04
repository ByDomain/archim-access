<?php

declare(strict_types=1);

namespace ArchIM\Access;

/**
 * A moment given with any offset, in UTC, where it enters Access (timestamps.md): its events and read models never mix
 * offsets.
 *
 * @internal
 */
final class Utc
{
    public static function of(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone(new \DateTimeZone('UTC'));
    }
}
