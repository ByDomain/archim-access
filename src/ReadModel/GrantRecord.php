<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

/** A role an account holds, everywhere (`resourceKind` and `resourceId` null) or on one resource. */
final readonly class GrantRecord
{
    public function __construct(
        public string $role,
        public ?string $resourceKind,
        public ?string $resourceId,
        public \DateTimeImmutable $grantedAt,
    ) {}
}
