<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\ModuleName;
use Assert\Assertion;

/**
 * The module's catalogue of permissions as its app publishes it at every deploy (ADR 0017), replacing the previous
 * one: a permission new to it joins its default roles, a permission it no longer holds leaves every role. A catalogue
 * published before the one Access holds changes nothing, so catalogues may arrive in any order.
 */
final readonly class ReplacePermissionCatalogue
{
    /** @param list<CataloguedPermission> $permissions */
    public function __construct(
        public ModuleName $module,
        public array $permissions,
        public \DateTimeImmutable $publishedAt,
    ) {
        $names = [];
        foreach ($permissions as $permission) {
            Assertion::true($permission->permission->module()->equals($module), \sprintf('Permission %s is not of module %s', $permission->permission, $module));
            Assertion::notInArray($permission->permission->name, $names, \sprintf('Permission %s is in the catalogue twice', $permission->permission));
            $names[] = $permission->permission->name;
        }
    }
}
