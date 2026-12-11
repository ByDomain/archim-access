<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;

/**
 * A role with its permissions, each in a module's catalogue. Defining it again with the same permissions changes
 * nothing; with others it is refused (change its permissions instead).
 *
 * An account defining it (`definedBy`) puts into it only permissions it holds itself, everywhere (no escalation);
 * `null` is the deployment itself.
 */
final readonly class DefineRole
{
    /** @param list<Permission> $permissions */
    public function __construct(
        public RoleName $role,
        public array $permissions,
        public \DateTimeImmutable $definedAt,
        public ?AccountId $definedBy = null,
    ) {}
}
