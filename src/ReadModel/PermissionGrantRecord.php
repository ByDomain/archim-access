<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

/**
 * A permission an account holds through one of its grants: everywhere (`resourceKind` and `resourceId` null) or on
 * one resource. Held whatever the account's status: the caller denies an account that is not active.
 */
final readonly class PermissionGrantRecord
{
    public function __construct(
        public string $permission,
        public ?string $resourceKind,
        public ?string $resourceId,
    ) {}
}
