<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The account `id` is suspended: it is denied everywhere until it is activated again. */
final readonly class AccountSuspended implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.account_suspended';

    public function __construct(
        public string $id,
        public int $version,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
