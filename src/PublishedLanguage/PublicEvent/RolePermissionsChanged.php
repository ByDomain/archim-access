<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The role `id` holds `permissions` from now on, all of them, by name; every grant of it follows. */
final readonly class RolePermissionsChanged implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.role_permissions_changed';

    /** @param list<string> $permissions */
    public function __construct(
        public string $id,
        public int $version,
        public array $permissions,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
