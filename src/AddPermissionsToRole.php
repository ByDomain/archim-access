<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;

/**
 * Sent by `PermissionCatalogues` for the permissions new to a module's catalogue whose default role is `role`, a
 * shipped role, which is defined with them if it is not defined yet. Internal to Access.
 */
final readonly class AddPermissionsToRole
{
    public const string ROUTING = 'access.role.add_permissions';

    /** @param list<Permission> $permissions */
    public function __construct(
        public RoleName $role,
        public array $permissions,
        public \DateTimeImmutable $addedAt,
    ) {}
}
