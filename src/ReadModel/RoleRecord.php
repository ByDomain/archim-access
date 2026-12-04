<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

/** A defined role, its permissions by name, and whether it is shipped with Access. */
final readonly class RoleRecord
{
    /** @param list<string> $permissions */
    public function __construct(
        public string $role,
        public array $permissions,
        public bool $shipped,
    ) {}
}
