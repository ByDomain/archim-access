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
use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\Resource;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\PublishedLanguage\Subject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every private event of Access survives the event store unchanged, in the stored shape shown here. */
final class AccessEventConvertersTest extends TestCase
{
    private const string ACCOUNT = 'a0a90ad3-9303-538c-8dbd-dfb7a1a37be8';
    private const string PARTY = '3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b';
    private const string ISSUER = 'https://id.example.com';
    private const string AT = '2026-12-04T09:00:00.123456+00:00';

    /** @return iterable<string, array{object, array<string, mixed>, string, string}> */
    public static function event_provider(): iterable
    {
        $account = AccountId::ofString(self::ACCOUNT);
        $at = new \DateTimeImmutable(self::AT);
        $change = ['accountId' => self::ACCOUNT, 'kind' => 'person', 'issuer' => self::ISSUER, 'subject' => 'anna'];
        $person = [$account, AccountKind::PERSON, Issuer::of(self::ISSUER), Subject::of('anna'), $at];
        yield 'registered for a party' => [
            new AccountRegistered($account, AccountKind::CLIENT, Issuer::of(self::ISSUER), Subject::of('erp'), AccountStatus::ACTIVE, PartyId::ofString(self::PARTY), $at),
            ['accountId' => self::ACCOUNT, 'kind' => 'client', 'issuer' => self::ISSUER, 'subject' => 'erp', 'status' => 'active', 'party' => self::PARTY, 'registeredAt' => self::AT],
            'fromAccountRegistered', 'toAccountRegistered',
        ];
        yield 'registered for nobody' => [
            new AccountRegistered($account, AccountKind::PERSON, Issuer::of(self::ISSUER), Subject::of('anna'), AccountStatus::AWAITING_ACTIVATION, null, $at),
            ['accountId' => self::ACCOUNT, 'kind' => 'person', 'issuer' => self::ISSUER, 'subject' => 'anna', 'status' => 'awaiting_activation', 'party' => null, 'registeredAt' => self::AT],
            'fromAccountRegistered', 'toAccountRegistered',
        ];
        yield 'linked to a party' => [new AccountLinkedToParty($account, PartyId::ofString(self::PARTY), $at), ['accountId' => self::ACCOUNT, 'party' => self::PARTY, 'linkedAt' => self::AT], 'fromAccountLinkedToParty', 'toAccountLinkedToParty'];
        yield 'activated' => [new AccountActivated(...$person), $change + ['activatedAt' => self::AT], 'fromAccountActivated', 'toAccountActivated'];
        yield 'suspended' => [new AccountSuspended(...$person), $change + ['suspendedAt' => self::AT], 'fromAccountSuspended', 'toAccountSuspended'];
        yield 'credentials reset requested' => [new CredentialsResetRequested(...$person), $change + ['requestedAt' => self::AT], 'fromCredentialsResetRequested', 'toCredentialsResetRequested'];
        yield 'granted everywhere' => [new RoleGranted($account, Grant::everywhere(RoleName::of('viewer')), $at), ['accountId' => self::ACCOUNT, 'grant' => ['role' => 'viewer', 'resource' => null], 'grantedAt' => self::AT], 'fromRoleGranted', 'toRoleGranted'];
        yield 'revoked on a resource' => [
            new RoleRevoked($account, Grant::on(RoleName::of('editor'), Resource::of(ResourceKind::of('channel'), 'web-shop')), $at),
            ['accountId' => self::ACCOUNT, 'grant' => ['role' => 'editor', 'resource' => ['kind' => 'channel', 'id' => 'web-shop']], 'revokedAt' => self::AT],
            'fromRoleRevoked', 'toRoleRevoked',
        ];
        yield 'role defined' => [new RoleDefined(RoleName::of('editor'), [Permission::of('party.manage'), Permission::of('party.view')], $at), ['role' => 'editor', 'permissions' => ['party.manage', 'party.view'], 'definedAt' => self::AT], 'fromRoleDefined', 'toRoleDefined'];
        yield 'role changed' => [new RolePermissionsChanged(RoleName::of('editor'), [], $at), ['role' => 'editor', 'permissions' => [], 'changedAt' => self::AT], 'fromRolePermissionsChanged', 'toRolePermissionsChanged'];
        yield 'role removed' => [new RoleRemoved(RoleName::of('auditor'), $at), ['role' => 'auditor', 'removedAt' => self::AT], 'fromRoleRemoved', 'toRoleRemoved'];
        yield 'catalogue replaced' => [
            new PermissionCatalogueReplaced(ModuleName::of('party'), [new CataloguedPermission(Permission::of('party.view'), 'See parties', [RoleName::of('viewer')], [ResourceKind::of('party')])], [Permission::of('party.view')], [Permission::of('party.manage')], $at),
            ['module' => 'party', 'permissions' => [['permission' => 'party.view', 'description' => 'See parties', 'defaultRoles' => ['viewer'], 'resourceKinds' => ['party']]], 'added' => ['party.view'], 'dropped' => ['party.manage'], 'publishedAt' => self::AT],
            'fromPermissionCatalogueReplaced', 'toPermissionCatalogueReplaced',
        ];
    }

    /** @param array<string, mixed> $stored */
    #[Test]
    #[DataProvider('event_provider')]
    public function an_event_is_stored_in_its_shape_and_read_back_unchanged(object $event, array $stored, string $from, string $to): void
    {
        $converters = new AccessEventConverters();
        $json = json_decode(json_encode($converters->{$from}($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame($stored, $json);
        self::assertEquals($event, $converters->{$to}($json));
        self::assertSame(serialize($event), serialize($converters->{$to}($json)), 'the same classes, not only equal strings');
    }

    #[Test]
    public function every_private_event_has_its_pair_of_converters(): void
    {
        $events = array_map(static fn(string $file): string => basename($file, '.php'), glob(__DIR__ . '/../../../src/Event/*.php') ?: []);
        $tested = array_unique(array_map(static fn(array $case): string => new \ReflectionClass($case[0])->getShortName(), iterator_to_array(self::event_provider())));
        sort($tested);

        self::assertSame($events, array_values($tested));
    }

    #[Test]
    public function a_date_not_in_the_stored_shape_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a stored date: 2026-12-04T09:00:00+00:00');

        StoredValues::toDate('2026-12-04T09:00:00+00:00');
    }

    #[Test]
    public function an_aggregate_id_is_stored_as_its_string(): void
    {
        $converters = new AccessIdConverters();

        self::assertSame(self::ACCOUNT, $converters->fromAccountId($converters->toAccountId(self::ACCOUNT)));
        self::assertSame('editor', $converters->fromRoleName($converters->toRoleName('editor')));
        self::assertSame('party', $converters->fromModuleName($converters->toModuleName('party')));
    }
}
