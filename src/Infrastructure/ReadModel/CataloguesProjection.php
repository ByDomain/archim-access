<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ReadModel;

use ArchIM\Access\Event\PermissionCatalogueReplaced;
use ArchIM\Access\Infrastructure\Converter\StoredValues;
use ArchIM\Access\PermissionCatalogue;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * The modules' catalogues as they stand, from the `access_permission_catalogue` stream: one row per module and one per
 * permission, its description, default roles and kinds of resource as JSON arrays. Synchronous: read by the next
 * command (`DbalAccessReferences`) and by the queries.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(PermissionCatalogue::class)]
final readonly class CataloguesProjection
{
    public const string NAME = 'access_catalogues';
    public const string CATALOGUES = 'access_catalogues';
    public const string PERMISSIONS = 'access_catalogue_permissions';
    private const array TABLES = [self::PERMISSIONS, self::CATALOGUES];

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
    public function whenPermissionCatalogueReplaced(PermissionCatalogueReplaced $event): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::CATALOGUES . ' (module, published_at) VALUES (:module, :publishedAt)
             ON CONFLICT (module) DO UPDATE SET published_at = excluded.published_at',
            ['module' => $event->module->name, 'publishedAt' => StoredValues::date($event->publishedAt)],
        );
        $this->connection()->delete(self::PERMISSIONS, ['module' => $event->module->name]);
        foreach ($event->permissions as $permission) {
            $stored = StoredValues::cataloguedPermission($permission);
            $this->connection()->insert(self::PERMISSIONS, [
                'permission' => $stored['permission'],
                'module' => $event->module->name,
                'description' => $stored['description'],
                'default_roles' => json_encode($stored['defaultRoles'], \JSON_THROW_ON_ERROR),
                'resource_kinds' => json_encode($stored['resourceKinds'], \JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /**
     * The tables; idempotent. Also run by the module's migration: the commands read them before the first catalogue is
     * projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::CATALOGUES . ' (
                module TEXT PRIMARY KEY,
                published_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS ' . self::PERMISSIONS . ' (
                permission TEXT PRIMARY KEY,
                module TEXT NOT NULL,
                description TEXT NOT NULL,
                default_roles JSONB NOT NULL,
                resource_kinds JSONB NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::PERMISSIONS . '_module ON ' . self::PERMISSIONS . ' (module)',
        ];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
