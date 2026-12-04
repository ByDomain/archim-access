<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The role `id` is no longer defined; no account held a grant of it. */
final readonly class RoleRemoved implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.role_removed';

    public function __construct(
        public string $id,
        public int $version,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
