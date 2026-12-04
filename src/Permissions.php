<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\PublishedLanguage\Permission;

/**
 * Sets of permissions as Access keeps them: without repetitions, by name.
 *
 * @internal
 */
final class Permissions
{
    /**
     * @param list<Permission> $permissions
     *
     * @return list<Permission>
     */
    public static function set(array $permissions): array
    {
        $set = [];
        foreach ($permissions as $permission) {
            $set[$permission->name] = $permission;
        }
        ksort($set);

        return array_values($set);
    }

    /**
     * @param list<Permission> $permissions
     *
     * @return list<string>
     */
    public static function names(array $permissions): array
    {
        return array_map(static fn(Permission $permission): string => $permission->name, $permissions);
    }

    /**
     * @param list<Permission> $left
     * @param list<Permission> $right
     */
    public static function same(array $left, array $right): bool
    {
        return self::names(self::set($left)) === self::names(self::set($right));
    }

    /**
     * @param list<Permission> $from
     * @param list<Permission> $without
     *
     * @return list<Permission> by name
     */
    public static function without(array $from, array $without): array
    {
        $excluded = self::names($without);

        return self::set(array_filter($from, static fn(Permission $permission): bool => !\in_array($permission->name, $excluded, true)));
    }
}
