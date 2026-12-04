<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ReadModel;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\ReadModel\AccessQueriesGateway;
use ArchIM\Access\ReadModel\AccountRecord;
use ArchIM\Access\ReadModel\CataloguedPermissionRecord;
use ArchIM\Access\ReadModel\CatalogueRecord;
use ArchIM\Access\ReadModel\FindAccounts;
use ArchIM\Access\ReadModel\GrantRecord;
use ArchIM\Access\ReadModel\PermissionGrantRecord;
use ArchIM\Access\ReadModel\RoleRecord;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Answers `AccessQueriesGateway` from the tables of `AccountsProjection`, `RolesProjection` and `CataloguesProjection`.
 */
final readonly class DbalAccessQueries
{
    private const string ACCOUNTS = AccountsProjection::ACCOUNTS;
    private const string GRANTS = AccountsProjection::GRANTS;

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[QueryHandler(AccessQueriesGateway::ACCOUNT)]
    public function account(#[Payload] AccountId $accountId): ?AccountRecord
    {
        $rows = $this->connection()->fetchAllAssociative('SELECT * FROM ' . self::ACCOUNTS . ' WHERE account_id = ?', [(string) $accountId]);

        return $this->withGrants($rows)[0] ?? null;
    }

    /** @return list<AccountRecord> */
    #[QueryHandler(AccessQueriesGateway::ACCOUNTS)]
    public function accounts(#[Payload] FindAccounts $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . self::ACCOUNTS . '
              WHERE (CAST(:status AS text) IS NULL OR status = :status) AND (CAST(:party AS uuid) IS NULL OR party_id = CAST(:party AS uuid))
              ORDER BY issuer, subject LIMIT :limit OFFSET :offset',
            ['status' => $query->status?->value, 'party' => $query->party === null ? null : (string) $query->party, 'limit' => $query->limit, 'offset' => $query->offset],
        );

        return $this->withGrants($rows);
    }

    /** @return list<PermissionGrantRecord> */
    #[QueryHandler(AccessQueriesGateway::PERMISSIONS_OF)]
    public function permissionsOf(#[Payload] AccountId $accountId): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT DISTINCT p.permission, g.resource_kind, g.resource_id
               FROM ' . self::GRANTS . ' g JOIN ' . RolesProjection::PERMISSIONS . ' p ON p.role = g.role
              WHERE g.account_id = ?
              ORDER BY p.permission, g.resource_kind, g.resource_id',
            [(string) $accountId],
        );

        return array_map(static fn(array $row): PermissionGrantRecord => new PermissionGrantRecord($row['permission'], self::orNull($row['resource_kind']), self::orNull($row['resource_id'])), $rows);
    }

    /** @return list<RoleRecord> */
    #[QueryHandler(AccessQueriesGateway::ROLES)]
    public function roles(): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT r.role, p.permission FROM ' . RolesProjection::ROLES . ' r LEFT JOIN ' . RolesProjection::PERMISSIONS . ' p ON p.role = r.role ORDER BY r.role, p.permission',
        );
        $permissions = [];
        foreach ($rows as $row) {
            $permissions[$row['role']] ??= [];
            if ($row['permission'] !== null) {
                $permissions[$row['role']][] = $row['permission'];
            }
        }

        return array_map(static fn(string $role, array $held): RoleRecord => new RoleRecord($role, $held, RoleName::of($role)->isShipped()), array_keys($permissions), array_values($permissions));
    }

    /** @return list<CatalogueRecord> */
    #[QueryHandler(AccessQueriesGateway::CATALOGUES)]
    public function catalogues(): array
    {
        $permissions = [];
        foreach ($this->connection()->fetchAllAssociative('SELECT * FROM ' . CataloguesProjection::PERMISSIONS . ' ORDER BY permission') as $row) {
            $permissions[$row['module']][] = new CataloguedPermissionRecord(
                $row['permission'],
                $row['description'],
                json_decode($row['default_roles'], true, flags: \JSON_THROW_ON_ERROR),
                json_decode($row['resource_kinds'], true, flags: \JSON_THROW_ON_ERROR),
            );
        }

        return array_map(
            static fn(array $row): CatalogueRecord => new CatalogueRecord($row['module'], new \DateTimeImmutable($row['published_at']), $permissions[$row['module']] ?? []),
            $this->connection()->fetchAllAssociative('SELECT * FROM ' . CataloguesProjection::CATALOGUES . ' ORDER BY module'),
        );
    }

    /**
     * @param list<array<string, mixed>> $rows of accounts
     *
     * @return list<AccountRecord>
     */
    private function withGrants(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $grants = [];
        foreach ($this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . self::GRANTS . ' WHERE account_id IN (?) ORDER BY role, resource_kind, resource_id',
            [array_column($rows, 'account_id')],
            [ArrayParameterType::STRING],
        ) as $grant) {
            $grants[$grant['account_id']][] = new GrantRecord($grant['role'], self::orNull($grant['resource_kind']), self::orNull($grant['resource_id']), new \DateTimeImmutable($grant['granted_at']));
        }

        return array_map(static fn(array $row): AccountRecord => new AccountRecord(
            $row['account_id'],
            $row['kind'],
            $row['issuer'],
            $row['subject'],
            $row['status'],
            $row['party_id'],
            new \DateTimeImmutable($row['registered_at']),
            $grants[$row['account_id']] ?? [],
        ), $rows);
    }

    /** A grant everywhere is stored with an empty resource. */
    private static function orNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
