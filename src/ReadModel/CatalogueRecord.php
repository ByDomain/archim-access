<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

/** A module's catalogue as its app last published it, its permissions by name. */
final readonly class CatalogueRecord
{
    /** @param list<CataloguedPermissionRecord> $permissions */
    public function __construct(
        public string $module,
        public \DateTimeImmutable $publishedAt,
        public array $permissions,
    ) {}
}
