<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\PublishedLanguage\Command\InviteAccount;
use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use ArchIM\Access\TrustedIssuers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValuesTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function refused_provider(): iterable
    {
        yield 'an issuer that is not a URL' => [static fn() => Issuer::of('keycloak'), 'An issuer is the URL of an OpenID Connect provider, got "keycloak"'];
        yield 'an issuer with a space' => [static fn() => Issuer::of('https://id.example.com/realms/arch im'), 'An issuer is the URL of an OpenID Connect provider'];
        yield 'an issuer followed by a new line' => [static fn() => Issuer::of("https://id.example.com\n"), 'An issuer is the URL of an OpenID Connect provider'];
        yield 'an issuer too long' => [static fn() => Issuer::of('https://' . str_repeat('a', 248)), 'An issuer has at most 255 characters'];
        yield 'an empty subject' => [static fn() => Subject::of(''), 'A subject is not empty'];
        yield 'a subject too long' => [static fn() => Subject::of(str_repeat('a', 256)), 'A subject has at most 255 characters'];
        yield 'a role in capitals' => [static fn() => RoleName::of('Editor'), '"Editor" is not a role: lowercase words joined by hyphens'];
        yield 'a role with a trailing hyphen' => [static fn() => RoleName::of('catalog-'), '"catalog-" is not a role'];
        yield 'a role followed by a new line' => [static fn() => RoleName::of("editor\n"), 'is not a role'];
        yield 'a role too long' => [static fn() => RoleName::of(str_repeat('a', 65)), 'A role has at most 64 characters'];
        yield 'a module with an underscore' => [static fn() => ModuleName::of('product_attribution'), '"product_attribution" is not a module'];
        yield 'a kind of resource with a dot' => [static fn() => ResourceKind::of('party.person'), '"party.person" is not a kind of resource'];
        yield 'a permission without its module' => [static fn() => Permission::of('view'), '"view" is not a permission: a module and an action, such as party.view'];
        yield 'a permission with a hyphen in its action' => [static fn() => Permission::of('party.view-all'), '"party.view-all" is not a permission'];
        yield 'a permission followed by a new line' => [static fn() => Permission::of("party.view\n"), 'is not a permission'];
        yield 'a permission too long' => [static fn() => Permission::of('party.' . str_repeat('a', 123)), 'A permission has at most 128 characters'];
        yield 'a resource without an id' => [static fn() => Resource::of(ResourceKind::of('channel'), ' '), 'A resource has an id'];
        yield 'a resource id too long' => [static fn() => Resource::of(ResourceKind::of('channel'), str_repeat('a', 256)), 'The id of a resource has at most 255 characters'];
        yield 'a permission without a description' => [static fn() => new CataloguedPermission(Permission::of('party.view'), ' '), 'Permission party.view has a description'];
        yield 'a description too long' => [static fn() => new CataloguedPermission(Permission::of('party.view'), str_repeat('a', 501)), 'The description of permission party.view has at most 500 characters'];
        yield 'a default role not shipped' => [static fn() => new CataloguedPermission(Permission::of('party.view'), 'See parties', [RoleName::of('auditor')]), 'Permission party.view names auditor as a default role; only the shipped roles (administrator, editor, viewer) are'];
        yield 'a permission of another module' => [static fn() => new ReplacePermissionCatalogue(ModuleName::of('party'), [new CataloguedPermission(Permission::of('product.view'), 'See products')], new \DateTimeImmutable()), 'Permission product.view is not of module party'];
        yield 'a permission twice' => [static fn() => new ReplacePermissionCatalogue(ModuleName::of('party'), [new CataloguedPermission(Permission::of('party.view'), 'See'), new CataloguedPermission(Permission::of('party.view'), 'See parties')], new \DateTimeImmutable()), 'Permission party.view is in the catalogue twice'];
        yield 'an invitation without an address' => [static fn() => new InviteAccount(Issuer::of('https://id.example.com'), 'anna', new \DateTimeImmutable()), 'An invitation is sent to an email address'];
        yield 'a trusted issuer that is not a URL' => [static fn() => TrustedIssuers::of(['keycloak' => true]), 'An issuer is the URL of an OpenID Connect provider'];
        yield 'a directory of an issuer that is not a URL' => [static fn() => ProviderDirectories::configured(['keycloak' => new \ArchIM\Access\Infrastructure\ProviderDirectory\InMemoryProviderDirectory()]), 'An issuer is the URL of an OpenID Connect provider'];
    }

    /** @param \Closure(): mixed $create */
    #[Test]
    #[DataProvider('refused_provider')]
    public function a_value_access_cannot_take_is_refused(\Closure $create, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $create();
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function accepted_provider(): iterable
    {
        yield 'a local issuer' => [static fn() => Issuer::of('http://localhost:8080/realms/archim')];
        yield 'an issuer of 255 characters' => [static fn() => Issuer::of('https://' . str_repeat('a', 247))];
        yield 'a subject of 255 characters' => [static fn() => Subject::of(str_repeat('a', 255))];
        yield 'a role of words' => [static fn() => RoleName::of('catalog-editor-2')];
        yield 'a role of 64 characters' => [static fn() => RoleName::of(str_repeat('a', 64))];
        yield 'a permission of a module of words' => [static fn() => Permission::of('product-attribution.manage_links')];
        yield 'a permission of 128 characters' => [static fn() => Permission::of('party.' . str_repeat('a', 122))];
        yield 'a resource id of 255 characters' => [static fn() => Resource::of(ResourceKind::of('channel'), str_repeat('a', 255))];
        yield 'a description of 500 characters' => [static fn() => new CataloguedPermission(Permission::of('party.view'), str_repeat('a', 500))];
    }

    /** @param \Closure(): mixed $create */
    #[Test]
    #[DataProvider('accepted_provider')]
    public function a_value_within_the_limits_is_taken(\Closure $create): void
    {
        self::assertNotNull($create());
    }

    #[Test]
    public function an_account_id_is_derived_from_the_issuer_and_the_subject_alone(): void
    {
        $issuer = Issuer::of('https://id.example.com');

        self::assertTrue(AccountId::of($issuer, Subject::of('anna'))->equals(AccountId::of(Issuer::of('https://id.example.com'), Subject::of('anna'))));
        self::assertFalse(AccountId::of($issuer, Subject::of('anna'))->equals(AccountId::of($issuer, Subject::of('bob'))));
        self::assertFalse(AccountId::of($issuer, Subject::of('anna'))->equals(AccountId::of(Issuer::of('https://id.example.org'), Subject::of('anna'))));
        self::assertSame('a0a90ad3-9303-538c-8dbd-dfb7a1a37be8', (string) AccountId::of($issuer, Subject::of('anna')), 'never changes: every account holds it');
        self::assertSame(5, AccountId::of($issuer, Subject::of('anna'))->value->getFields()->getVersion());
    }

    #[Test]
    public function a_catalogued_permission_keeps_its_roles_and_kinds_once_each_by_name(): void
    {
        $permission = new CataloguedPermission(Permission::of('party.view'), 'See parties', [RoleName::of('viewer'), RoleName::of('editor'), RoleName::of('viewer')], [ResourceKind::of('party'), ResourceKind::of('channel'), ResourceKind::of('party')]);

        self::assertEquals([RoleName::of('editor'), RoleName::of('viewer')], $permission->defaultRoles);
        self::assertEquals([ResourceKind::of('channel'), ResourceKind::of('party')], $permission->resourceKinds);
    }

    /** @return iterable<string, array{Grant, Grant, bool}> */
    public static function grants_provider(): iterable
    {
        $editor = RoleName::of('editor');
        $channel = ResourceKind::of('channel');
        yield 'the same role everywhere' => [Grant::everywhere($editor), Grant::of($editor, null), true];
        yield 'the same role on the same resource' => [Grant::on($editor, Resource::of($channel, 'web-shop')), Grant::on($editor, Resource::of($channel, 'web-shop')), true];
        yield 'everywhere and on a resource' => [Grant::everywhere($editor), Grant::on($editor, Resource::of($channel, 'web-shop')), false];
        yield 'on a resource and everywhere' => [Grant::on($editor, Resource::of($channel, 'web-shop')), Grant::everywhere($editor), false];
        yield 'another role' => [Grant::everywhere($editor), Grant::everywhere(RoleName::of('viewer')), false];
        yield 'another resource' => [Grant::on($editor, Resource::of($channel, 'web-shop')), Grant::on($editor, Resource::of($channel, 'b2b')), false];
        yield 'another kind of resource' => [Grant::on($editor, Resource::of($channel, 'web-shop')), Grant::on($editor, Resource::of(ResourceKind::of('party'), 'web-shop')), false];
    }

    #[Test]
    #[DataProvider('grants_provider')]
    public function grants_are_equal_by_role_and_resource(Grant $left, Grant $right, bool $equal): void
    {
        self::assertSame($equal, $left->equals($right));
    }

    #[Test]
    public function trusted_issuers_say_which_activate_their_accounts_at_once(): void
    {
        $issuers = TrustedIssuers::of(['https://id.example.com' => false, 'https://partners.example.com' => true]);

        self::assertTrue($issuers->trusts(Issuer::of('https://id.example.com')));
        self::assertFalse($issuers->activatesAtOnce(Issuer::of('https://id.example.com')));
        self::assertTrue($issuers->activatesAtOnce(Issuer::of('https://partners.example.com')));
        self::assertFalse($issuers->trusts(Issuer::of('https://id.example.org')));
        self::assertFalse($issuers->activatesAtOnce(Issuer::of('https://id.example.org')));
        self::assertFalse(TrustedIssuers::none()->trusts(Issuer::of('https://id.example.com')));
    }

    #[Test]
    public function access_s_own_catalogue_gives_its_permissions_to_the_administrator(): void
    {
        $catalogue = AccessPermissions::catalogue(new \DateTimeImmutable('2026-12-04T09:00:00+00:00'));

        self::assertSame('access', $catalogue->module->name);
        self::assertSame([AccessPermissions::MANAGE_ACCOUNTS, AccessPermissions::GRANT], array_map(static fn(CataloguedPermission $permission): string => $permission->permission->name, $catalogue->permissions));
        self::assertEquals([[RoleName::of('administrator')], [RoleName::of('administrator')]], array_map(static fn(CataloguedPermission $permission): array => $permission->defaultRoles, $catalogue->permissions));
    }
}
