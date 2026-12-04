<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\RoleName;

/** The role is no longer defined. Refused for a shipped role and for a role some account holds a grant of. */
final readonly class RemoveRole
{
    public function __construct(
        public RoleName $role,
        public \DateTimeImmutable $removedAt,
    ) {}
}
