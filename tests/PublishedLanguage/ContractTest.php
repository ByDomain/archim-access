<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use ArchIM\Access\AccessTestSupport;
use ArchIM\Access\Fixtures\InMemoryAccessReferences;
use ArchIM\Access\Fixtures\ModuleStandIn;
use ArchIM\Access\Infrastructure\Distributed\PermissionCataloguesReceiver;
use ArchIM\Access\PublishedLanguage\Command\ActivateAccount;
use ArchIM\Access\PublishedLanguage\Command\ChangeRolePermissions;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\GrantRole;
use ArchIM\Access\PublishedLanguage\Command\LinkAccountToParty;
use ArchIM\Access\PublishedLanguage\Command\RegisterOnSignIn;
use ArchIM\Access\PublishedLanguage\Command\RemoveRole;
use ArchIM\Access\PublishedLanguage\Command\RevokeRole;
use ArchIM\Access\PublishedLanguage\Command\SuspendAccount;
use ArchIM\Contract\Access\AccessContract;
use ArchIM\Messaging\PublicEvent as PublicEventContract;
use ArchIM\Messaging\PublicEventPayload;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The JSON contracts of Access's messages, from both sides: what it publishes matches its schemas, every example is
 * accepted, a module in another deployment resolves what an account may do from the examples and from what Access
 * publishes, and Access reads every example of the catalogue command a module's app sends.
 */
final class ContractTest extends TestCase
{
    public const string PUBLIC_EVENTS = AccessContract::PUBLIC_EVENTS;

    private const string DEFINITIONS = 'access.definitions.json';
    private const string LEFT_OUT = '(left out)';
    private const string CATALOGUE = AccessContract::DISTRIBUTED . Distributed\AccessCommands::REPLACE_PERMISSION_CATALOGUE . '.json';

    /** @return iterable<string, array{string}> */
    public static function schema_provider(): iterable
    {
        foreach ([...glob(self::PUBLIC_EVENTS . 'public.*.json') ?: [], ...glob(AccessContract::DISTRIBUTED . '*.json') ?: []] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    #[DataProvider('schema_provider')]
    public function every_example_of_a_schema_matches_it(string $schemaFile): void
    {
        $examples = JsonSchemaContract::examples($schemaFile);
        foreach ($examples as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
        }

        self::assertNotSame([], $examples);
    }

    #[Test]
    public function every_public_event_has_a_schema_named_after_it_and_no_schema_is_left_over(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../src/PublishedLanguage/PublicEvent/*.php') ?: [] as $file) {
            /** @var class-string<PublicEventContract> $class */
            $class = __NAMESPACE__ . '\\PublicEvent\\' . basename($file, '.php');
            $names[] = $class::publicName() . '.json';
        }
        $schemas = array_map(basename(...), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);
        sort($names);
        sort($schemas);

        self::assertNotSame([], $names);
        self::assertSame($schemas, $names);
        self::assertFileExists(self::PUBLIC_EVENTS . self::DEFINITIONS);
    }

    #[Test]
    public function every_command_access_accepts_has_a_schema_and_no_schema_is_left_over(): void
    {
        $commands = array_values(array_filter(new \ReflectionClass(Distributed\AccessCommands::class)->getConstants(), static fn(string $value, string $name): bool => $name !== 'SERVICE', \ARRAY_FILTER_USE_BOTH));
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(AccessContract::DISTRIBUTED . '*.json') ?: []);

        self::assertSame($schemas, $commands);
    }

    /** A new public event is re-publishable to a module deployed later (ADR 0010) unless it starts work elsewhere. */
    #[Test]
    public function every_public_event_with_a_schema_can_be_re_published(): void
    {
        $schemas = array_map(static fn(string $file): string => basename($file, '.json'), glob(self::PUBLIC_EVENTS . 'public.*.json') ?: []);

        self::assertEqualsCanonicalizing($schemas, RepublishablePublicEvents::PUBLIC_EVENTS);
    }

    #[Test]
    public function the_public_events_access_publishes_match_their_schemas_and_a_module_follows_them(): void
    {
        $references = new InMemoryAccessReferences();
        $references->know($party = PartyId::random());
        $ecotone = AccessTestSupport::bootstrap($references);
        $at = new \DateTimeImmutable('2026-12-04T09:00:00+00:00');
        $accounts = AccessTestSupport::accounts($ecotone);
        $roles = AccessTestSupport::roles($ecotone);
        AccessTestSupport::catalogues($ecotone)->replace(PermissionCataloguesReceiver::catalogue(JsonSchemaContract::examples(self::CATALOGUE)[0]));
        $roles->define(new DefineRole(RoleName::of('auditor'), [Permission::of('party.view')], $at));
        $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [], $at));
        $roles->remove(new RemoveRole(RoleName::of('auditor'), $at));
        $accounts->registerOnSignIn($anna = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), $at));
        $accounts->registerOnSignIn($bob = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), Subject::of('bob'), $at));
        $accounts->linkToParty(new LinkAccountToParty($anna->accountId, $party, $at));
        $accounts->activate(new ActivateAccount($anna->accountId, $at));
        $accounts->activate(new ActivateAccount($bob->accountId, $at));
        $accounts->grant(new GrantRole($anna->accountId, Grant::on(RoleName::of(RoleName::EDITOR), Resource::of(ResourceKind::of('party'), (string) $party)), $at));
        $accounts->grant(new GrantRole($anna->accountId, Grant::everywhere(RoleName::of(RoleName::VIEWER)), $at));
        $accounts->grant(new GrantRole($bob->accountId, Grant::everywhere(RoleName::of(RoleName::EDITOR)), $at));
        $accounts->revoke(new RevokeRole($anna->accountId, Grant::everywhere(RoleName::of(RoleName::VIEWER)), $at));
        $accounts->suspend(new SuspendAccount($bob->accountId, $at));
        $module = new ModuleStandIn();

        $published = [];
        foreach (array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEventContract) as $event) {
            $payload = json_decode(PublicEventPayload::toJson($event), true, flags: \JSON_THROW_ON_ERROR);
            JsonSchemaContract::assertMatches(self::PUBLIC_EVENTS . $event::publicName() . '.json', $payload);
            $module->receive($event::publicName(), $payload);
            $published[$event::publicName()] = true;
        }

        self::assertEqualsCanonicalizing(RepublishablePublicEvents::PUBLIC_EVENTS, array_keys($published), 'every public event is published and checked');
        self::assertTrue($module->isGranted(AccessTestSupport::ISSUER, 'anna', 'party.manage', 'party:' . $party));
        self::assertFalse($module->isGranted(AccessTestSupport::ISSUER, 'anna', 'party.manage', 'party:' . PartyId::random()), 'scoped to one party');
        self::assertFalse($module->isGranted(AccessTestSupport::ISSUER, 'anna', 'party.view'), 'viewer revoked; editor only on the party');
        self::assertFalse($module->isGranted(AccessTestSupport::ISSUER, 'bob', 'party.view'), 'suspended');
        self::assertSame((string) $party, $module->accounts[(string) $anna->accountId]['party']);
    }

    #[Test]
    #[DataProvider('public_event_schema_provider')]
    public function a_module_in_another_deployment_reads_every_example(string $schemaFile): void
    {
        $module = new ModuleStandIn();

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            $module->receive(basename($schemaFile, '.json'), $example);
        }

        self::assertNotSame([], [...$module->accounts, ...$module->grants, ...$module->roles]);
    }

    /** @return iterable<string, array{string}> */
    public static function public_event_schema_provider(): iterable
    {
        foreach (glob(self::PUBLIC_EVENTS . 'public.*.json') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[Test]
    public function access_reads_every_example_of_the_catalogue_command(): void
    {
        [$party, $catalog] = JsonSchemaContract::examples(self::CATALOGUE);

        $read = PermissionCataloguesReceiver::catalogue($party);
        $minimal = PermissionCataloguesReceiver::catalogue($catalog);

        self::assertSame('party', $read->module->name);
        self::assertSame(['party.view', 'party.manage'], array_map(static fn(CataloguedPermission $permission): string => $permission->permission->name, $read->permissions));
        self::assertSame(['administrator', 'editor', 'viewer'], array_map(static fn(RoleName $role): string => $role->name, $read->permissions[0]->defaultRoles));
        self::assertSame(['party'], array_map(static fn(ResourceKind $kind): string => $kind->name, $read->permissions[0]->resourceKinds));
        self::assertSame('2026-12-04T09:00:00.000000+00:00', $read->publishedAt->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2026-12-04T09:00:00.000000+00:00', $minimal->publishedAt->format('Y-m-d\TH:i:s.uP'), 'in UTC');
        self::assertSame([[], []], [$minimal->permissions[0]->defaultRoles, $minimal->permissions[0]->resourceKinds]);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function rejected_provider(): iterable
    {
        $grant = self::PUBLIC_EVENTS . 'public.access.role_granted.json';
        $registered = self::PUBLIC_EVENTS . 'public.access.account_registered.json';
        $catalogue = self::CATALOGUE;
        yield 'a role that is not a word' => [$grant, ['role' => 'Editor']];
        yield 'a resource without its id' => [$grant, ['resource' => ['kind' => 'channel']]];
        yield 'an account id that is not a UUID' => [$grant, ['id' => 'anna']];
        yield 'a status an account is not registered in' => [$registered, ['status' => 'suspended']];
        yield 'a kind of account' => [$registered, ['kind' => 'robot']];
        yield 'an issuer that is not a URL' => [$registered, ['issuer' => 'keycloak']];
        yield 'a default role that is not shipped' => [$catalogue, ['permissions' => [['permission' => 'party.view', 'description' => 'See parties', 'defaultRoles' => ['auditor']]]]];
        yield 'a permission without its module' => [$catalogue, ['permissions' => [['permission' => 'view', 'description' => 'See parties']]]];
        yield 'a blank description' => [$catalogue, ['permissions' => [['permission' => 'party.view', 'description' => ' ']]]];
        yield 'a catalogue without its moment' => [$catalogue, ['publishedAt' => self::LEFT_OUT]];
    }

    /** @param array<string, mixed> $change */
    #[Test]
    #[DataProvider('rejected_provider')]
    public function schemas_reject_what_the_other_side_could_not_read(string $schemaFile, array $change): void
    {
        $example = JsonSchemaContract::examples($schemaFile)[0];

        JsonSchemaContract::assertMatches($schemaFile, $example);
        JsonSchemaContract::assertRejects($schemaFile, array_filter($change + $example, static fn(mixed $value): bool => $value !== self::LEFT_OUT));
    }
}
