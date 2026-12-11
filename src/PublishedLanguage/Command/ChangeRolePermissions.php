<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;

/**
 * The permissions the defined role holds from now on, all of them, each in a module's catalogue.
 *
 * An account changing them (`changedBy`) adds only permissions it holds itself, everywhere (no escalation); it may
 * take away any. `null` is the deployment itself.
 */
final readonly class ChangeRolePermissions
{
    /** @param list<Permission> $permissions */
    public function __construct(
        public RoleName $role,
        public array $permissions,
        public \DateTimeImmutable $changedAt,
        public ?AccountId $changedBy = null,
    ) {}
}
