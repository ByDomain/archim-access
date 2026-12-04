<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/** The account `id` no longer holds `role` everywhere (`resource` null) or on `resource`. */
final readonly class RoleRevoked implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.role_revoked';

    /** @param ?array{kind: string, id: string} $resource */
    public function __construct(
        public string $id,
        public int $version,
        public string $role,
        public ?array $resource,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
