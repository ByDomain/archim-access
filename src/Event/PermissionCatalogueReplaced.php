<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\Permission;
use Ecotone\Modelling\Attribute\NamedEvent;

/**
 * The module's catalogue as it published it at `publishedAt`: every permission, those new to it (`added`) and those it
 * no longer holds (`dropped`).
 */
#[NamedEvent(self::NAME)]
final readonly class PermissionCatalogueReplaced
{
    public const string NAME = 'access.permission_catalogue_replaced';

    public function __construct(
        public ModuleName $module,
        /** @var list<CataloguedPermission> by name */
        public array $permissions,
        /** @var list<Permission> by name */
        public array $added,
        /** @var list<Permission> by name */
        public array $dropped,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
