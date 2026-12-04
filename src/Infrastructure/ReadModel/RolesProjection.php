<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ReadModel;

use ArchIM\Access\Event\RoleDefined;
use ArchIM\Access\Event\RolePermissionsChanged;
use ArchIM\Access\Event\RoleRemoved;
use ArchIM\Access\Infrastructure\Converter\StoredValues;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\Role;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * The defined roles and their permissions, from the `access_role` stream: a removed role loses its rows. Synchronous:
 * kept in the command's transaction, and read by the next command (`DbalAccessReferences`) and by the queries.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Role::class)]
final readonly class RolesProjection
{
    public const string NAME = 'access_roles';
    public const string ROLES = 'access_roles';
    public const string PERMISSIONS = 'access_role_permissions';
    private const array TABLES = [self::PERMISSIONS, self::ROLES];

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[ProjectionInitialization]
    public function initialize(): void
    {
        foreach (self::schemaSql() as $statement) {
            $this->connection()->executeStatement($statement);
        }
    }

    #[ProjectionReset]
    public function reset(): void
    {
        foreach (self::TABLES as $table) {
            $this->connection()->executeStatement("DELETE FROM " . $table);
        }
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        foreach (self::TABLES as $table) {
            $this->connection()->executeStatement("DROP TABLE IF EXISTS " . $table);
        }
    }

    #[EventHandler]
    public function whenRoleDefined(RoleDefined $event): void
    {
        $this->connection()->insert(self::ROLES, ['role' => $event->role->name, 'defined_at' => StoredValues::date($event->definedAt)]);
        $this->hold($event->role, $event->permissions);
    }

    #[EventHandler]
    public function whenRolePermissionsChanged(RolePermissionsChanged $event): void
    {
        $this->connection()->delete(self::PERMISSIONS, ['role' => $event->role->name]);
        $this->hold($event->role, $event->permissions);
    }

    #[EventHandler]
    public function whenRoleRemoved(RoleRemoved $event): void
    {
        $this->connection()->delete(self::PERMISSIONS, ['role' => $event->role->name]);
        $this->connection()->delete(self::ROLES, ['role' => $event->role->name]);
    }

    /**
     * The tables and their indexes; idempotent. Also run by the module's migration: the commands read them before the
     * first role is projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::ROLES . ' (
                role TEXT PRIMARY KEY,
                defined_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS ' . self::PERMISSIONS . ' (
                role TEXT NOT NULL,
                permission TEXT NOT NULL,
                PRIMARY KEY (role, permission)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::PERMISSIONS . '_permission ON ' . self::PERMISSIONS . ' (permission)',
        ];
    }

    /** @param list<Permission> $permissions */
    private function hold(RoleName $role, array $permissions): void
    {
        foreach (StoredValues::permissions($permissions) as $permission) {
            $this->connection()->insert(self::PERMISSIONS, ['role' => $role->name, 'permission' => $permission]);
        }
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
