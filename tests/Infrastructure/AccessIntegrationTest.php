<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure;

use ArchIM\Access\AccessTestSupport;
use ArchIM\Access\Account;
use ArchIM\Access\Event\AccountActivated;
use ArchIM\Access\Event\AccountLinkedToParty;
use ArchIM\Access\Event\AccountRegistered;
use ArchIM\Access\Event\RoleGranted;
use ArchIM\Access\Fixtures\RecordingDistributedBus;
use ArchIM\Access\Infrastructure\Config\AccessConfig;
use ArchIM\Access\Infrastructure\Party\KnownParties;
use ArchIM\Access\Infrastructure\Party\RegisteredParty;
use ArchIM\Access\Infrastructure\ProviderDirectory\InMemoryProviderDirectory;
use ArchIM\Access\Infrastructure\ReadModel\AccountsProjection;
use ArchIM\Access\Infrastructure\ReadModel\RolesProjection;
use ArchIM\Access\PublishedLanguage\AccountGateway;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Command\ActivateAccount;
use ArchIM\Access\PublishedLanguage\Command\ChangeRolePermissions;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\GrantRole;
use ArchIM\Access\PublishedLanguage\Command\InviteAccount;
use ArchIM\Access\PublishedLanguage\Command\LinkAccountToParty;
use ArchIM\Access\PublishedLanguage\Command\RegisterAccount;
use ArchIM\Access\PublishedLanguage\Command\RegisterOnSignIn;
use ArchIM\Access\PublishedLanguage\Command\RemoveRole;
use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use ArchIM\Access\PublishedLanguage\Command\RevokeRole;
use ArchIM\Access\PublishedLanguage\Command\SuspendAccount;
use ArchIM\Access\PublishedLanguage\Distributed\AccessCommands;
use ArchIM\Access\PublishedLanguage\Exception\AccessRefused;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\PermissionCatalogueGateway;
use ArchIM\Access\PublishedLanguage\RepublishablePublicEvents;
use ArchIM\Access\PublishedLanguage\Resource;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleGateway;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\PublishedLanguage\Subject;
use ArchIM\Access\ReadModel\AccessQueriesGateway;
use ArchIM\Access\ReadModel\AccountRecord;
use ArchIM\Access\ReadModel\CataloguedPermissionRecord;
use ArchIM\Access\ReadModel\CatalogueRecord;
use ArchIM\Access\ReadModel\FindAccounts;
use ArchIM\Access\ReadModel\GrantRecord;
use ArchIM\Access\ReadModel\PermissionGrantRecord;
use ArchIM\Access\ReadModel\RoleRecord;
use ArchIM\Access\Role;
use ArchIM\Contract\Access\AccessContract;
use ArchIM\Contract\Party\PartyContract;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishPublicEvents;
use ArchIM\Testing\JsonSchemaContract;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * Access on real PostgreSQL: its read models kept in the command's transaction and read by the next command and by the
 * queries, Party's registrations and other deployments' catalogues received, the calls to the provider directory on
 * Access's own channel, and its public events through the outbox, live and re-published.
 *
 * Other modules' messages are sent here on the local bus with the payload already an array, built from the examples of
 * their schemas; the JSON decoding of a Distributed Bus delivery (`JsonArrayConverter`) belongs to the runtime package.
 * That the handlers are `#[Distributed]` is checked by `ArchitectureTest`. The database outlives a test, so each one
 * names its modules, roles and subjects afresh.
 */
#[Group('integration')]
final class AccessIntegrationTest extends TestCase
{
    private const string AT = '2026-12-04T09:00:00+00:00';

    protected function setUp(): void
    {
        AccessDatabase::requireDatabase($this);
    }

    #[Test]
    public function a_party_registered_in_party_becomes_known_through_the_module_s_own_channel_once(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        AccessDatabase::drain($ecotone, AccessConfig::PARTY_EVENTS);
        $party = PartyId::random();
        $register = new RegisterAccount(self::issuer(), self::subject(), AccountKind::PERSON, self::date(self::AT), $party);

        AccessTestSupport::assertRefused(fn() => $this->accounts($ecotone)->register($register), \sprintf('Party %s is not known (yet) from Party\'s public events', $party));
        $eventId = Uuid::uuid4()->toString();
        $this->receiveRegistration($ecotone, $party, $eventId);
        $this->receiveRegistration($ecotone, $redelivered = PartyId::random(), $eventId);
        self::assertSame(2, AccessDatabase::waitingMessages(AccessConfig::PARTY_EVENTS), 'waiting on the module\'s channel, not handled in the delivery');
        AccessDatabase::drain($ecotone, AccessConfig::PARTY_EVENTS);
        $this->receiveRegistration($ecotone, $party, Uuid::uuid4()->toString(), version: 5);
        AccessDatabase::drain($ecotone, AccessConfig::PARTY_EVENTS);

        self::assertFalse(
            AccessDatabase::connection()->fetchOne('SELECT 1 FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $redelivered]),
            'a delivery repeating a public event id is dropped, whatever it carries',
        );
        self::assertSame(
            ['kind' => 'person', 'version' => 1],
            AccessDatabase::connection()->fetchAssociative('SELECT kind, version FROM ' . KnownParties::TABLE . ' WHERE party_id = ?', [(string) $party]),
            'a repeated registration under a new event id changes nothing',
        );
        $this->accounts($ecotone)->register($register);
        self::assertSame((string) $party, $this->queries($ecotone)->account($register->accountId)?->partyId);
    }

    #[Test]
    public function an_account_its_grants_and_the_permissions_they_give_are_read_as_the_commands_left_them(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        $module = self::module()->name;
        $this->catalogues($ecotone)->replace(self::catalogue($module, self::AT, 'view', 'manage'));
        $auditor = self::role();
        $this->roles($ecotone)->define(new DefineRole($auditor, [Permission::of($module . '.view')], self::date(self::AT)));
        AccessDatabase::knowParty($party = PartyId::random());
        $accounts = $this->accounts($ecotone);
        $accounts->registerOnSignIn($anna = new RegisterOnSignIn(self::issuer(), $subject = self::subject(), self::date('2026-12-04T10:00:00+01:00')));
        $accounts->linkToParty(new LinkAccountToParty($anna->accountId, $party, self::date(self::AT)));
        $accounts->activate(new ActivateAccount($anna->accountId, self::date(self::AT)));
        $channel = Resource::of(ResourceKind::of('channel'), 'web-shop');
        $accounts->grant(new GrantRole($anna->accountId, Grant::everywhere($auditor), self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::on(RoleName::of(RoleName::EDITOR), $channel), self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::on(RoleName::of(RoleName::VIEWER), $channel), self::date(self::AT)));
        $accounts->revoke(new RevokeRole($anna->accountId, Grant::on(RoleName::of(RoleName::VIEWER), $channel), self::date(self::AT)));
        $accounts->registerOnSignIn($bob = new RegisterOnSignIn(self::issuer(), self::subject(), self::date(self::AT)));
        $queries = $this->queries($ecotone);

        $account = $queries->account($anna->accountId);
        self::assertEquals(
            new AccountRecord((string) $anna->accountId, 'person', AccessDatabase::ISSUER, $subject->value, 'active', (string) $party, self::date(self::AT), [
                new GrantRecord($auditor->name, null, null, self::date(self::AT)),
                new GrantRecord('editor', 'channel', 'web-shop', self::date(self::AT)),
            ]),
            $account,
        );
        self::assertSame([null, null], [$account?->grants[0]->resourceKind, $account?->grants[0]->resourceId], 'a grant everywhere, strictly');
        $everywhere = array_values(array_filter($queries->permissionsOf($anna->accountId), static fn(PermissionGrantRecord $held): bool => $held->permission === $module . '.view' && $held->resourceKind === null));
        self::assertCount(1, $everywhere);
        self::assertNull($everywhere[0]->resourceId);
        self::assertNull($queries->account(AccountId::of(self::issuer(), self::subject())));
        self::assertEquals([$account], $queries->accounts(new FindAccounts(party: $party)));
        self::assertEquals([$account], $queries->accounts(new FindAccounts(AccountStatus::ACTIVE, $party)));
        self::assertSame([], $queries->accounts(new FindAccounts(AccountStatus::SUSPENDED, $party)));
        self::assertSame([], $queries->accounts(new FindAccounts(party: $party, offset: 1)));
        self::assertSame('awaiting_activation', $queries->account($bob->accountId)?->status);
        self::assertEquals(
            [
                new PermissionGrantRecord($module . '.manage', 'channel', 'web-shop'),
                new PermissionGrantRecord($module . '.view', null, null),
                new PermissionGrantRecord($module . '.view', 'channel', 'web-shop'),
            ],
            array_values(array_filter($queries->permissionsOf($anna->accountId), static fn(PermissionGrantRecord $held): bool => str_starts_with($held->permission, $module . '.'))),
            'through the auditor everywhere and the editor on the channel; the viewer was revoked',
        );
        self::assertEquals(new RoleRecord($auditor->name, [$module . '.view'], false), self::roleNamed($queries, $auditor->name));
        self::assertTrue(self::roleNamed($queries, 'editor')?->shipped);
        self::assertEquals(
            new CatalogueRecord($module, self::date(self::AT), [
                new CataloguedPermissionRecord($module . '.manage', 'Manage', ['administrator', 'editor'], ['channel']),
                new CataloguedPermissionRecord($module . '.view', 'View', ['administrator', 'editor', 'viewer'], ['channel']),
            ]),
            array_values(array_filter($queries->catalogues(), static fn(CatalogueRecord $catalogue): bool => $catalogue->module === $module))[0] ?? null,
        );
    }

    /** The grants of the granting account, read from the database: everywhere, or on the resource of the grant. */
    #[Test]
    public function an_account_grants_only_the_permissions_it_holds_where_it_holds_them(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        $module = self::module()->name;
        $this->catalogues($ecotone)->replace(self::catalogue($module, self::AT, 'view', 'manage'));
        [$viewer, $manager] = [self::role(), self::role()];
        $this->roles($ecotone)->define(new DefineRole($viewer, [Permission::of($module . '.view')], self::date(self::AT)));
        $this->roles($ecotone)->define(new DefineRole($manager, [Permission::of($module . '.view'), Permission::of($module . '.manage')], self::date(self::AT)));
        $accounts = $this->accounts($ecotone);
        $accounts->registerOnSignIn($anna = new RegisterOnSignIn(self::issuer(), self::subject(), self::date(self::AT)));
        $accounts->registerOnSignIn($bob = new RegisterOnSignIn(self::issuer(), self::subject(), self::date(self::AT)));
        $webShop = Resource::of(ResourceKind::of('channel'), 'web-shop');
        $accounts->grant(new GrantRole($anna->accountId, Grant::everywhere($viewer), self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::on($manager, $webShop), self::date(self::AT)));

        $granted = [Grant::everywhere($viewer), Grant::on($viewer, $webShop), Grant::on($manager, $webShop)];
        foreach ($granted as $grant) {
            $accounts->grant(new GrantRole($bob->accountId, $grant, self::date(self::AT), $anna->accountId));
        }
        foreach ([Grant::everywhere($manager), Grant::on($manager, Resource::of(ResourceKind::of('channel'), 'b2b')), Grant::on($manager, Resource::of(ResourceKind::of('shop'), 'web-shop'))] as $beyond) {
            try {
                $accounts->grant(new GrantRole($bob->accountId, $beyond, self::date(self::AT), $anna->accountId));
                self::fail(\sprintf('%s was granted', $beyond));
            } catch (AccessRefused $refused) {
                self::assertStringContainsString('may not grant', $refused->getMessage());
            }
        }

        self::assertCount(\count($granted), $this->queries($ecotone)->account($bob->accountId)->grants ?? []);
    }

    /** Only the account's grants everywhere count: a role on one resource puts nothing into a role. */
    #[Test]
    public function an_account_puts_into_a_role_only_the_permissions_it_holds_everywhere(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        $module = self::module()->name;
        $this->catalogues($ecotone)->replace(self::catalogue($module, self::AT, 'view', 'manage', 'export'));
        [$viewer, $manager] = [self::role(), self::role()];
        $this->roles($ecotone)->define(new DefineRole($viewer, [Permission::of($module . '.view')], self::date(self::AT)));
        $this->roles($ecotone)->define(new DefineRole($manager, [Permission::of($module . '.manage')], self::date(self::AT)));
        $accounts = $this->accounts($ecotone);
        $accounts->registerOnSignIn($anna = new RegisterOnSignIn(self::issuer(), self::subject(), self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::everywhere($viewer), self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::on($manager, Resource::of(ResourceKind::of('channel'), 'web-shop')), self::date(self::AT)));

        $this->roles($ecotone)->define(new DefineRole($defined = self::role(), [Permission::of($module . '.view')], self::date(self::AT), $anna->accountId));
        try {
            $this->roles($ecotone)->define(new DefineRole(self::role(), [Permission::of($module . '.view'), Permission::of($module . '.manage'), Permission::of($module . '.export')], self::date(self::AT), $anna->accountId));
            self::fail('A role holding what its account does not hold everywhere was defined');
        } catch (AccessRefused $refused) {
            self::assertSame(\sprintf('Account %s may not put %s.export, %s.manage into a role: it does not hold them everywhere', $anna->accountId, $module, $module), $refused->getMessage());
        }

        self::assertSame([$module . '.view'], self::roleNamed($this->queries($ecotone), $defined->name)?->permissions);
    }

    #[Test]
    public function a_permission_no_longer_in_a_catalogue_leaves_every_role_holding_it_in_the_database(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        $module = self::module()->name;
        $this->catalogues($ecotone)->replace(self::catalogue($module, self::AT, 'view', 'manage'));
        $auditor = self::role();
        $this->roles($ecotone)->define(new DefineRole($auditor, [Permission::of($module . '.manage'), Permission::of($module . '.view')], self::date(self::AT)));

        $this->catalogues($ecotone)->replace(self::catalogue($module, '2026-12-05T09:00:00+00:00', 'view'));

        self::assertSame(
            [],
            AccessDatabase::connection()->fetchFirstColumn('SELECT role FROM ' . RolesProjection::PERMISSIONS . ' WHERE permission = ?', [$module . '.manage']),
        );
        self::assertSame([$module . '.view'], self::roleNamed($this->queries($ecotone), $auditor->name)?->permissions);
        self::assertContains($module . '.view', self::roleNamed($this->queries($ecotone), 'viewer')?->permissions ?? []);
        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage(\sprintf('Permission %s.manage is in no module\'s catalogue', $module));
        $this->roles($ecotone)->changePermissions(new ChangeRolePermissions($auditor, [Permission::of($module . '.manage')], self::date(self::AT)));
    }

    #[Test]
    public function a_role_some_account_holds_is_not_removed_and_an_undefined_role_is_not_granted(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        $module = self::module()->name;
        $this->catalogues($ecotone)->replace(self::catalogue($module, self::AT, 'view'));
        $auditor = self::role();
        $this->roles($ecotone)->define(new DefineRole($auditor, [Permission::of($module . '.view')], self::date(self::AT)));
        $accounts = $this->accounts($ecotone);
        $accounts->registerOnSignIn($anna = new RegisterOnSignIn(self::issuer(), self::subject(), self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::everywhere($auditor), self::date(self::AT)));

        AccessTestSupport::assertRefused(fn() => $this->roles($ecotone)->remove(new RemoveRole($auditor, self::date(self::AT))), \sprintf('Role %s is granted; revoke its grants first', $auditor));
        $accounts->revoke(new RevokeRole($anna->accountId, Grant::everywhere($auditor), self::date(self::AT)));
        $this->roles($ecotone)->remove(new RemoveRole($auditor, self::date(self::AT)));

        self::assertNull(self::roleNamed($this->queries($ecotone), $auditor->name));
        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage(\sprintf('Role %s is not defined', $auditor));
        $accounts->grant(new GrantRole($anna->accountId, Grant::everywhere($auditor), self::date(self::AT)));
    }

    #[Test]
    public function a_module_s_catalogue_sent_by_its_deployment_replaces_the_one_held_unless_it_is_older(): void
    {
        $ecotone = AccessDatabase::bootstrap();
        $module = self::module()->name;
        $example = JsonSchemaContract::examples(AccessContract::DISTRIBUTED . AccessCommands::REPLACE_PERMISSION_CATALOGUE . '.json')[0];
        $permission = static fn(string $action, string $description): array => ['permission' => $module . '.' . $action, 'description' => $description, 'defaultRoles' => ['viewer'], 'resourceKinds' => []];

        $ecotone->sendCommandWithRoutingKey(AccessCommands::REPLACE_PERMISSION_CATALOGUE, ['module' => $module, 'publishedAt' => '2026-12-05T10:00:00+01:00', 'permissions' => [$permission('view', 'See')]] + $example);
        $ecotone->sendCommandWithRoutingKey(AccessCommands::REPLACE_PERMISSION_CATALOGUE, ['module' => $module, 'publishedAt' => '2026-12-04T09:00:00+00:00', 'permissions' => [$permission('export', 'Export')]] + $example);

        $catalogue = array_values(array_filter($this->queries($ecotone)->catalogues(), static fn(CatalogueRecord $held): bool => $held->module === $module))[0];
        self::assertEquals(self::date('2026-12-05T09:00:00+00:00'), $catalogue->publishedAt);
        self::assertSame([$module . '.view'], array_map(static fn($held): string => $held->permission, $catalogue->permissions), 'the older catalogue, delivered late, changes nothing');
    }

    #[Test]
    public function the_provider_directory_is_called_on_access_s_own_channel_once_the_change_committed(): void
    {
        $directory = new InMemoryProviderDirectory();
        $ecotone = AccessDatabase::bootstrap(directory: $directory);
        AccessDatabase::drain($ecotone, AccessConfig::PROVIDER_DIRECTORY);
        $email = 'anna-' . Uuid::uuid4()->toString() . '@example.com';
        $id = $this->accounts($ecotone)->invite(new InviteAccount(self::issuer(), $email, self::date(self::AT)));
        $subject = $directory->invite($email);

        $this->accounts($ecotone)->suspend(new SuspendAccount($id, self::date(self::AT)));

        self::assertSame(1, AccessDatabase::waitingMessages(AccessConfig::PROVIDER_DIRECTORY));
        self::assertTrue($directory->isEnabled($subject));
        AccessDatabase::drain($ecotone, AccessConfig::PROVIDER_DIRECTORY);
        self::assertFalse($directory->isEnabled($subject));
        self::assertSame('suspended', $this->queries($ecotone)->account($id)?->status);
        self::assertFalse(AccessDatabase::connection()->fetchOne('SELECT 1 FROM ' . AccountsProjection::ACCOUNTS . ' WHERE subject = ?', [$email]), 'the address stays at the provider');
    }

    #[Test]
    public function every_public_event_leaves_through_the_outbox_as_its_schema_describes(): void
    {
        AccessDatabase::clearChannel(OutboxConfig::CHANNEL);
        $distributedBus = new RecordingDistributedBus();
        $ecotone = AccessDatabase::bootstrap($distributedBus);
        $this->everyFact($ecotone);

        $ecotone->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        $names = [];
        foreach ($distributedBus->published as $message) {
            $names[] = $message['routingKey'];
            JsonSchemaContract::assertMatches(AccessContract::PUBLIC_EVENTS . $message['routingKey'] . '.json', json_decode($message['payload'], true, flags: \JSON_THROW_ON_ERROR));
        }
        self::assertEqualsCanonicalizing(RepublishablePublicEvents::PUBLIC_EVENTS, array_values(array_unique($names)), 'every kind of public event travelled');
    }

    #[Test]
    public function the_history_of_accounts_and_roles_comes_out_as_it_was_published(): void
    {
        AccessDatabase::clearChannel(OutboxConfig::CHANNEL);
        AccessDatabase::clearChannel(OutboxConfig::REPUBLICATION);
        $ecotone = AccessDatabase::bootstrap();
        [$account, $role] = $this->everyFact($ecotone);
        $live = self::of([(string) $account, $role->name], AccessDatabase::waitingIn(OutboxConfig::CHANNEL));

        $ecotone->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('party', RepublishablePublicEvents::PUBLIC_EVENTS));
        $republished = self::of([(string) $account, $role->name], AccessDatabase::waitingIn(OutboxConfig::REPUBLICATION));
        AccessDatabase::clearChannel(OutboxConfig::REPUBLICATION);

        self::assertSame(['party'], array_values(array_unique(array_column($republished, 'consumer'))), 'addressed to the consumer');
        self::assertSame(self::byEventId($live), self::byEventId($republished), 'the live publication, by event id, payload and moment of the fact');
        self::assertSame(
            [AccountRegistered::NAME, AccountLinkedToParty::NAME, AccountActivated::NAME, RoleGranted::NAME],
            array_slice(AccessDatabase::storedEventNames(Account::STREAM, (string) $account), 0, 4),
            'stored under their names, never their classes',
        );
        self::assertNotSame([], AccessDatabase::storedEventNames(Role::STREAM, $role->name));
    }

    /**
     * An account and a role going through every public fact of Access.
     *
     * @return array{AccountId, RoleName}
     */
    private function everyFact(FlowTestSupport $ecotone): array
    {
        $module = self::module()->name;
        $this->catalogues($ecotone)->replace(self::catalogue($module, self::AT, 'view', 'manage'));
        $role = self::role();
        $roles = $this->roles($ecotone);
        $roles->define(new DefineRole($role, [Permission::of($module . '.view')], self::date(self::AT)));
        $roles->changePermissions(new ChangeRolePermissions($role, [Permission::of($module . '.manage')], self::date(self::AT)));
        AccessDatabase::knowParty($party = PartyId::random());
        $accounts = $this->accounts($ecotone);
        $accounts->registerOnSignIn($anna = new RegisterOnSignIn(self::issuer(), self::subject(), self::date(self::AT)));
        $accounts->linkToParty(new LinkAccountToParty($anna->accountId, $party, self::date(self::AT)));
        $accounts->activate(new ActivateAccount($anna->accountId, self::date(self::AT)));
        $accounts->grant(new GrantRole($anna->accountId, Grant::on($role, Resource::of(ResourceKind::of('channel'), 'web-shop')), self::date(self::AT)));
        $accounts->revoke(new RevokeRole($anna->accountId, Grant::on($role, Resource::of(ResourceKind::of('channel'), 'web-shop')), self::date(self::AT)));
        $accounts->suspend(new SuspendAccount($anna->accountId, self::date(self::AT)));
        $roles->remove(new RemoveRole($role, self::date(self::AT)));

        return [$anna->accountId, $role];
    }

    private function receiveRegistration(FlowTestSupport $ecotone, PartyId $party, string $eventId, int $version = 1): void
    {
        $name = RegisteredParty::PERSON_REGISTERED;
        $example = JsonSchemaContract::examples(PartyContract::PUBLIC_EVENTS . $name . '.json')[0];
        $ecotone->publishEventWithRoutingKey($name, ['id' => (string) $party, 'version' => $version] + $example, metadata: [MessageHeaders::PUBLIC_EVENT_ID => $eventId]);
    }

    private static function catalogue(string $module, string $publishedAt, string ...$actions): ReplacePermissionCatalogue
    {
        $roles = ['view' => ['viewer', 'editor', 'administrator'], 'manage' => ['editor', 'administrator']];

        return new ReplacePermissionCatalogue(ModuleName::of($module), array_map(
            static fn(string $action): CataloguedPermission => new CataloguedPermission(Permission::of($module . '.' . $action), ucfirst($action), array_map(RoleName::of(...), $roles[$action] ?? []), [ResourceKind::of('channel')]),
            array_values($actions),
        ), self::date($publishedAt));
    }

    private static function roleNamed(AccessQueriesGateway $queries, string $name): ?RoleRecord
    {
        return array_values(array_filter($queries->roles(), static fn(RoleRecord $role): bool => $role->role === $name))[0] ?? null;
    }

    /**
     * @param list<string>                                                                                                   $ids
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    private static function of(array $ids, array $messages): array
    {
        return array_values(array_filter($messages, static fn(array $message): bool => \in_array($message['payload']['id'], $ids, true)));
    }

    /**
     * @param list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}> $messages
     *
     * @return array<string, array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>}>
     */
    private static function byEventId(array $messages): array
    {
        $byId = [];
        foreach ($messages as $message) {
            unset($message['consumer']);
            $byId[$message['eventId']] = $message;
        }
        ksort($byId);

        return $byId;
    }

    private function accounts(FlowTestSupport $ecotone): AccountGateway
    {
        return $ecotone->getGateway(AccountGateway::class);
    }

    private function roles(FlowTestSupport $ecotone): RoleGateway
    {
        return $ecotone->getGateway(RoleGateway::class);
    }

    private function catalogues(FlowTestSupport $ecotone): PermissionCatalogueGateway
    {
        return $ecotone->getGateway(PermissionCatalogueGateway::class);
    }

    private function queries(FlowTestSupport $ecotone): AccessQueriesGateway
    {
        return $ecotone->getGateway(AccessQueriesGateway::class);
    }

    private static function issuer(): Issuer
    {
        return Issuer::of(AccessDatabase::ISSUER);
    }

    private static function subject(): Subject
    {
        return Subject::of(Uuid::uuid4()->toString());
    }

    /** A module of its own for each test: the database outlives it. */
    private static function module(): ModuleName
    {
        return ModuleName::of('test-' . substr(str_replace('-', '', Uuid::uuid4()->toString()), 0, 12));
    }

    private static function role(): RoleName
    {
        return RoleName::of('auditor-' . substr(str_replace('-', '', Uuid::uuid4()->toString()), 0, 12));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
