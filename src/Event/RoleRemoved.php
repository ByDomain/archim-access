<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The role is no longer defined; no account held a grant of it. */
#[NamedEvent(self::NAME)]
final readonly class RoleRemoved
{
    public const string NAME = 'access.role_removed';

    public function __construct(
        public RoleName $role,
        public \DateTimeImmutable $removedAt,
    ) {}
}
