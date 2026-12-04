<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\Converter;

use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\Resource;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleName;

/**
 * The stored shape of the values inside Access's private events, shared by the hand-written event converters, the read
 * models and the public events. Dates are ISO 8601 with microseconds; a grant everywhere has a null resource.
 *
 * @internal
 */
final class StoredValues
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    public static function date(\DateTimeImmutable $date): string
    {
        return $date->format(self::DATE_FORMAT);
    }

    public static function toDate(string $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $date) ?: throw new \InvalidArgumentException('Not a stored date: ' . $date);
    }

    /** @return array{role: string, resource: ?array{kind: string, id: string}} */
    public static function grant(Grant $grant): array
    {
        return ['role' => $grant->role->name, 'resource' => $grant->resource?->toArray()];
    }

    /** @param array{role: string, resource: ?array{kind: string, id: string}} $grant */
    public static function toGrant(array $grant): Grant
    {
        return Grant::of(RoleName::of($grant['role']), $grant['resource'] === null ? null : Resource::fromArray($grant['resource']));
    }

    /**
     * @param list<Permission> $permissions
     *
     * @return list<string>
     */
    public static function permissions(array $permissions): array
    {
        return array_map(static fn(Permission $permission): string => $permission->name, $permissions);
    }

    /**
     * @param list<string> $permissions
     *
     * @return list<Permission>
     */
    public static function toPermissions(array $permissions): array
    {
        return array_map(Permission::of(...), $permissions);
    }

    /** @return array{permission: string, description: string, defaultRoles: list<string>, resourceKinds: list<string>} */
    public static function cataloguedPermission(CataloguedPermission $permission): array
    {
        return [
            'permission' => $permission->permission->name,
            'description' => $permission->description,
            'defaultRoles' => array_map(static fn(RoleName $role): string => $role->name, $permission->defaultRoles),
            'resourceKinds' => array_map(static fn(ResourceKind $kind): string => $kind->name, $permission->resourceKinds),
        ];
    }

    /** @param array{permission: string, description: string, defaultRoles: list<string>, resourceKinds: list<string>} $permission */
    public static function toCataloguedPermission(array $permission): CataloguedPermission
    {
        return new CataloguedPermission(
            Permission::of($permission['permission']),
            $permission['description'],
            array_map(RoleName::of(...), $permission['defaultRoles']),
            array_map(ResourceKind::of(...), $permission['resourceKinds']),
        );
    }
}
