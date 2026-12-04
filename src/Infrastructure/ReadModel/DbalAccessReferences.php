<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ReadModel;

use ArchIM\Access\AccessReferences;
use ArchIM\Access\Infrastructure\Converter\StoredValues;
use ArchIM\Access\Infrastructure\Party\KnownParties;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Interop\Queue\ConnectionFactory;

/**
 * `AccessReferences` from Access's tables, on the command's connection, so a command sees what the previous one wrote:
 * the parties of `KnownParties` and the read models of roles, grants and catalogues.
 */
final readonly class DbalAccessReferences implements AccessReferences
{
    public function __construct(private ConnectionFactory $connectionFactory) {}

    public function isPartyKnown(PartyId $party): bool
    {
        return $this->exists('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]);
    }

    public function isRoleDefined(RoleName $role): bool
    {
        return $this->exists('SELECT 1 FROM ' . RolesProjection::ROLES . ' WHERE role = ?', [$role->name]);
    }

    public function isRoleGranted(RoleName $role): bool
    {
        return $this->exists('SELECT 1 FROM ' . AccountsProjection::GRANTS . ' WHERE role = ? LIMIT 1', [$role->name]);
    }

    public function isPermissionCatalogued(Permission $permission): bool
    {
        return $this->exists('SELECT 1 FROM ' . CataloguesProjection::PERMISSIONS . ' WHERE permission = ?', [$permission->name]);
    }

    public function rolesHolding(array $permissions): array
    {
        $roles = $this->connection()->fetchFirstColumn(
            'SELECT DISTINCT role FROM ' . RolesProjection::PERMISSIONS . ' WHERE permission IN (?) ORDER BY role',
            [StoredValues::permissions($permissions)],
            [ArrayParameterType::STRING],
        );

        return array_map(static fn(mixed $role): RoleName => RoleName::of((string) $role), $roles);
    }

    /** @param list<string> $parameters */
    private function exists(string $sql, array $parameters): bool
    {
        return $this->connection()->fetchOne($sql, $parameters) !== false;
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
