<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

use ArchIM\Access\PublishedLanguage\AccountId;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of Access, answered by `Infrastructure\ReadModel\DbalAccessQueries` from the read models kept in the
 * command's transaction. Used by Access's own HTTP API (`GET /access/v1/me` first of all); other modules keep their
 * own projections of its public events. An account is found by the id its issuer and subject give
 * (`AccountId::of()`).
 */
#[DbalTransaction]
interface AccessQueriesGateway
{
    public const string ACCOUNT = 'access.read.account';
    public const string ACCOUNTS = 'access.read.accounts';
    public const string PERMISSIONS_OF = 'access.read.permissions-of';
    public const string ROLES = 'access.read.roles';
    public const string CATALOGUES = 'access.read.catalogues';

    #[BusinessMethod(self::ACCOUNT)]
    public function account(#[Payload] AccountId $accountId): ?AccountRecord;

    /** @return list<AccountRecord> by issuer, then subject */
    #[BusinessMethod(self::ACCOUNTS)]
    public function accounts(#[Payload] FindAccounts $query): array;

    /** @return list<PermissionGrantRecord> by permission, then resource; the grants of a role not defined give none */
    #[BusinessMethod(self::PERMISSIONS_OF)]
    public function permissionsOf(#[Payload] AccountId $accountId): array;

    /** @return list<RoleRecord> by name */
    #[BusinessMethod(self::ROLES)]
    public function roles(): array;

    /** @return list<CatalogueRecord> by module */
    #[BusinessMethod(self::CATALOGUES)]
    public function catalogues(): array;
}
