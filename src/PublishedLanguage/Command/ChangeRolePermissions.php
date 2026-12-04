<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;

/** The permissions the defined role holds from now on, all of them, each in a module's catalogue. */
final readonly class ChangeRolePermissions
{
    /** @param list<Permission> $permissions */
    public function __construct(
        public RoleName $role,
        public array $permissions,
        public \DateTimeImmutable $changedAt,
    ) {}
}
