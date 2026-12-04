<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * The account `id` holds `role` everywhere (`resource` null) or on one `resource` of a module, by its kind and id. Its
 * permissions are those of the role, as Access publishes them.
 */
final readonly class RoleGranted implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.role_granted';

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
