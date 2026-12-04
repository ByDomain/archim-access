<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\Converter;

use ArchIM\Access\Event\AccountActivated;
use ArchIM\Access\Event\AccountLinkedToParty;
use ArchIM\Access\Event\AccountRegistered;
use ArchIM\Access\Event\AccountSuspended;
use ArchIM\Access\Event\CredentialsResetRequested;
use ArchIM\Access\Event\PermissionCatalogueReplaced;
use ArchIM\Access\Event\RoleDefined;
use ArchIM\Access\Event\RoleGranted;
use ArchIM\Access\Event\RolePermissionsChanged;
use ArchIM\Access\Event\RoleRemoved;
use ArchIM\Access\Event\RoleRevoked;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of Access's streams (`access_account`, `access_role`,
 * `access_permission_catalogue`) for the event store, in the shape described by `StoredValues`; changing it needs an
 * upcaster for the events already stored.
 */
final class AccessEventConverters
{
    #[Converter]
    public function fromAccountRegistered(AccountRegistered $event): array
    {
        return [
            'accountId' => (string) $event->accountId,
            'kind' => $event->kind->value,
            'issuer' => $event->issuer->value,
            'subject' => $event->subject->value,
            'status' => $event->status->value,
            'party' => $event->party === null ? null : (string) $event->party,
            'registeredAt' => StoredValues::date($event->registeredAt),
        ];
    }

    #[Converter]
    public function toAccountRegistered(array $event): AccountRegistered
    {
        return new AccountRegistered(
            AccountId::ofString($event['accountId']),
            AccountKind::from($event['kind']),
            Issuer::of($event['issuer']),
            Subject::of($event['subject']),
            AccountStatus::from($event['status']),
            $event['party'] === null ? null : PartyId::ofString($event['party']),
            StoredValues::toDate($event['registeredAt']),
        );
    }

    #[Converter]
    public function fromAccountLinkedToParty(AccountLinkedToParty $event): array
    {
        return ['accountId' => (string) $event->accountId, 'party' => (string) $event->party, 'linkedAt' => StoredValues::date($event->linkedAt)];
    }

    #[Converter]
    public function toAccountLinkedToParty(array $event): AccountLinkedToParty
    {
        return new AccountLinkedToParty(AccountId::ofString($event['accountId']), PartyId::ofString($event['party']), StoredValues::toDate($event['linkedAt']));
    }

    #[Converter]
    public function fromAccountActivated(AccountActivated $event): array
    {
        return self::fromAccountChange($event->accountId, $event->kind, $event->issuer, $event->subject, 'activatedAt', $event->activatedAt);
    }

    #[Converter]
    public function toAccountActivated(array $event): AccountActivated
    {
        return new AccountActivated(...self::toAccountChange($event, 'activatedAt'));
    }

    #[Converter]
    public function fromAccountSuspended(AccountSuspended $event): array
    {
        return self::fromAccountChange($event->accountId, $event->kind, $event->issuer, $event->subject, 'suspendedAt', $event->suspendedAt);
    }

    #[Converter]
    public function toAccountSuspended(array $event): AccountSuspended
    {
        return new AccountSuspended(...self::toAccountChange($event, 'suspendedAt'));
    }

    #[Converter]
    public function fromCredentialsResetRequested(CredentialsResetRequested $event): array
    {
        return self::fromAccountChange($event->accountId, $event->kind, $event->issuer, $event->subject, 'requestedAt', $event->requestedAt);
    }

    #[Converter]
    public function toCredentialsResetRequested(array $event): CredentialsResetRequested
    {
        return new CredentialsResetRequested(...self::toAccountChange($event, 'requestedAt'));
    }

    #[Converter]
    public function fromRoleGranted(RoleGranted $event): array
    {
        return ['accountId' => (string) $event->accountId, 'grant' => StoredValues::grant($event->grant), 'grantedAt' => StoredValues::date($event->grantedAt)];
    }

    #[Converter]
    public function toRoleGranted(array $event): RoleGranted
    {
        return new RoleGranted(AccountId::ofString($event['accountId']), StoredValues::toGrant($event['grant']), StoredValues::toDate($event['grantedAt']));
    }

    #[Converter]
    public function fromRoleRevoked(RoleRevoked $event): array
    {
        return ['accountId' => (string) $event->accountId, 'grant' => StoredValues::grant($event->grant), 'revokedAt' => StoredValues::date($event->revokedAt)];
    }

    #[Converter]
    public function toRoleRevoked(array $event): RoleRevoked
    {
        return new RoleRevoked(AccountId::ofString($event['accountId']), StoredValues::toGrant($event['grant']), StoredValues::toDate($event['revokedAt']));
    }

    #[Converter]
    public function fromRoleDefined(RoleDefined $event): array
    {
        return ['role' => $event->role->name, 'permissions' => StoredValues::permissions($event->permissions), 'definedAt' => StoredValues::date($event->definedAt)];
    }

    #[Converter]
    public function toRoleDefined(array $event): RoleDefined
    {
        return new RoleDefined(RoleName::of($event['role']), StoredValues::toPermissions($event['permissions']), StoredValues::toDate($event['definedAt']));
    }

    #[Converter]
    public function fromRolePermissionsChanged(RolePermissionsChanged $event): array
    {
        return ['role' => $event->role->name, 'permissions' => StoredValues::permissions($event->permissions), 'changedAt' => StoredValues::date($event->changedAt)];
    }

    #[Converter]
    public function toRolePermissionsChanged(array $event): RolePermissionsChanged
    {
        return new RolePermissionsChanged(RoleName::of($event['role']), StoredValues::toPermissions($event['permissions']), StoredValues::toDate($event['changedAt']));
    }

    #[Converter]
    public function fromRoleRemoved(RoleRemoved $event): array
    {
        return ['role' => $event->role->name, 'removedAt' => StoredValues::date($event->removedAt)];
    }

    #[Converter]
    public function toRoleRemoved(array $event): RoleRemoved
    {
        return new RoleRemoved(RoleName::of($event['role']), StoredValues::toDate($event['removedAt']));
    }

    #[Converter]
    public function fromPermissionCatalogueReplaced(PermissionCatalogueReplaced $event): array
    {
        return [
            'module' => $event->module->name,
            'permissions' => array_map(StoredValues::cataloguedPermission(...), $event->permissions),
            'added' => StoredValues::permissions($event->added),
            'dropped' => StoredValues::permissions($event->dropped),
            'publishedAt' => StoredValues::date($event->publishedAt),
        ];
    }

    #[Converter]
    public function toPermissionCatalogueReplaced(array $event): PermissionCatalogueReplaced
    {
        return new PermissionCatalogueReplaced(
            ModuleName::of($event['module']),
            array_map(StoredValues::toCataloguedPermission(...), $event['permissions']),
            StoredValues::toPermissions($event['added']),
            StoredValues::toPermissions($event['dropped']),
            StoredValues::toDate($event['publishedAt']),
        );
    }

    /** @return array{accountId: string, kind: string, issuer: string, subject: string} and the moment under `$at` */
    private static function fromAccountChange(AccountId $accountId, AccountKind $kind, Issuer $issuer, Subject $subject, string $at, \DateTimeImmutable $moment): array
    {
        return ['accountId' => (string) $accountId, 'kind' => $kind->value, 'issuer' => $issuer->value, 'subject' => $subject->value, $at => StoredValues::date($moment)];
    }

    /**
     * @param array<string, string> $event
     *
     * @return array{AccountId, AccountKind, Issuer, Subject, \DateTimeImmutable}
     */
    private static function toAccountChange(array $event, string $at): array
    {
        return [AccountId::ofString($event['accountId']), AccountKind::from($event['kind']), Issuer::of($event['issuer']), Subject::of($event['subject']), StoredValues::toDate($event[$at])];
    }
}
