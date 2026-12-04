<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ReadModel;

use ArchIM\Access\Account;
use ArchIM\Access\Event\AccountActivated;
use ArchIM\Access\Event\AccountLinkedToParty;
use ArchIM\Access\Event\AccountRegistered;
use ArchIM\Access\Event\AccountSuspended;
use ArchIM\Access\Event\RoleGranted;
use ArchIM\Access\Event\RoleRevoked;
use ArchIM\Access\Infrastructure\Converter\StoredValues;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Accounts and their grants, from the `access_account` stream: one row per account (unique by issuer and subject) and
 * one per grant it holds (`resource_kind` and `resource_id` empty for a grant everywhere, so the key is unique).
 * Synchronous: kept in the command's transaction, and read by the next command (`DbalAccessReferences`) and by the
 * queries.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Account::class)]
final readonly class AccountsProjection
{
    public const string NAME = 'access_accounts';
    public const string ACCOUNTS = 'access_accounts';
    public const string GRANTS = 'access_grants';
    private const array TABLES = [self::GRANTS, self::ACCOUNTS];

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
    public function whenAccountRegistered(AccountRegistered $event): void
    {
        $this->connection()->insert(self::ACCOUNTS, [
            'account_id' => (string) $event->accountId,
            'kind' => $event->kind->value,
            'issuer' => $event->issuer->value,
            'subject' => $event->subject->value,
            'status' => $event->status->value,
            'party_id' => $event->party === null ? null : (string) $event->party,
            'registered_at' => StoredValues::date($event->registeredAt),
        ]);
    }

    #[EventHandler]
    public function whenAccountLinkedToParty(AccountLinkedToParty $event): void
    {
        $this->connection()->update(self::ACCOUNTS, ['party_id' => (string) $event->party], ['account_id' => (string) $event->accountId]);
    }

    #[EventHandler]
    public function whenAccountActivated(AccountActivated $event): void
    {
        $this->connection()->update(self::ACCOUNTS, ['status' => AccountStatus::ACTIVE->value], ['account_id' => (string) $event->accountId]);
    }

    #[EventHandler]
    public function whenAccountSuspended(AccountSuspended $event): void
    {
        $this->connection()->update(self::ACCOUNTS, ['status' => AccountStatus::SUSPENDED->value], ['account_id' => (string) $event->accountId]);
    }

    #[EventHandler]
    public function whenRoleGranted(RoleGranted $event): void
    {
        $this->connection()->insert(self::GRANTS, ['account_id' => (string) $event->accountId, ...self::grantKey($event->grant->role->name, $event->grant->resource?->kind->name, $event->grant->resource?->id), 'granted_at' => StoredValues::date($event->grantedAt)]);
    }

    #[EventHandler]
    public function whenRoleRevoked(RoleRevoked $event): void
    {
        $this->connection()->delete(self::GRANTS, ['account_id' => (string) $event->accountId, ...self::grantKey($event->grant->role->name, $event->grant->resource?->kind->name, $event->grant->resource?->id)]);
    }

    /**
     * The tables and their indexes; idempotent. Also run by the module's migration: the commands read them before the
     * first account is projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::ACCOUNTS . ' (
                account_id UUID PRIMARY KEY,
                kind TEXT NOT NULL,
                issuer TEXT NOT NULL,
                subject TEXT NOT NULL,
                status TEXT NOT NULL,
                party_id UUID,
                registered_at TIMESTAMPTZ NOT NULL,
                UNIQUE (issuer, subject)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::ACCOUNTS . '_party ON ' . self::ACCOUNTS . ' (party_id)',
            'CREATE TABLE IF NOT EXISTS ' . self::GRANTS . ' (
                account_id UUID NOT NULL,
                role TEXT NOT NULL,
                resource_kind TEXT NOT NULL,
                resource_id TEXT NOT NULL,
                granted_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (account_id, role, resource_kind, resource_id)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::GRANTS . '_role ON ' . self::GRANTS . ' (role)',
        ];
    }

    /**
     * A grant everywhere has an empty resource, so that the key of the table is unique.
     *
     * @return array{role: string, resource_kind: string, resource_id: string}
     */
    private static function grantKey(string $role, ?string $kind, ?string $id): array
    {
        return ['role' => $role, 'resource_kind' => $kind ?? '', 'resource_id' => $id ?? ''];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
