<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;

/** Sent by `PermissionCatalogues` for the permissions a module's catalogue no longer holds. Internal to Access. */
final readonly class WithdrawPermissionsFromRole
{
    public const string ROUTING = 'access.role.withdraw_permissions';

    /** @param list<Permission> $permissions */
    public function __construct(
        public RoleName $role,
        public array $permissions,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
