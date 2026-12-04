<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

/** A permission in its module's catalogue: what it lets an account do, its default roles and kinds of resource. */
final readonly class CataloguedPermissionRecord
{
    /**
     * @param list<string> $defaultRoles
     * @param list<string> $resourceKinds
     */
    public function __construct(
        public string $permission,
        public string $description,
        public array $defaultRoles,
        public array $resourceKinds,
    ) {}
}
