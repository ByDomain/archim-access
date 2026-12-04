<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The role `id` (its name) holds `permissions`, by name; also a role defined again after it was removed. */
final readonly class RoleDefined implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.role_defined';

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
