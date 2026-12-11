<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Event\RoleDefined;
use ArchIM\Access\Event\RolePermissionsChanged;
use ArchIM\Access\Event\RoleRemoved;
use ArchIM\Access\PublishedLanguage\AccessPermissions;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Command\ChangeRolePermissions;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\GrantRole;
use ArchIM\Access\PublishedLanguage\Command\RegisterOnSignIn;
use ArchIM\Access\PublishedLanguage\Command\RemoveRole;
use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use ArchIM\Access\PublishedLanguage\Command\RevokeRole;
use ArchIM\Access\PublishedLanguage\Exception\AccessRefused;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\PublicEvent;
use ArchIM\Access\PublishedLanguage\Resource;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleName;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    private const string AT = '2026-12-04T09:00:00+00:00';

    #[Test]
    public function a_role_of_catalogued_permissions_is_defined_once(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);

        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view'), self::permission('party.export'), self::permission('party.view')], self::date('2026-12-04T10:00:00+01:00')));
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.export'), self::permission('party.view')], self::date(self::AT)));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals([new RoleDefined(RoleName::of('auditor'), [self::permission('party.export'), self::permission('party.view')], self::date(self::AT))], self::ofClass($recorded, RoleDefined::class), 'by name, without repetitions; the same permissions again change nothing');
        self::assertEquals([new PublicEvent\RoleDefined('auditor', 1, ['party.export', 'party.view'])], self::ofClass($recorded, PublicEvent\RoleDefined::class));
    }

    #[Test]
    public function a_role_defined_with_other_permissions_is_refused(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT)));

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Role auditor is already defined with other permissions');
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.export')], self::date(self::AT)));
    }

    #[Test]
    public function a_role_holds_only_permissions_in_a_catalogue(): void
    {
        $roles = AccessTestSupport::roles(self::withPartyCatalogue());

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Permission party.erase is in no module\'s catalogue');
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view'), self::permission('party.erase')], self::date(self::AT)));
    }

    #[Test]
    public function the_permissions_of_a_role_are_changed_all_at_once(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT)));
        $ecotone->getRecordedEvents();

        $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [self::permission('party.view'), self::permission('party.export')], self::date(self::AT)));
        $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [self::permission('party.export'), self::permission('party.view')], self::date(self::AT)));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals([new RolePermissionsChanged(RoleName::of('auditor'), [self::permission('party.export'), self::permission('party.view')], self::date(self::AT))], self::ofClass($recorded, RolePermissionsChanged::class), 'the same set again changes nothing');
        self::assertEquals([new PublicEvent\RolePermissionsChanged('auditor', 2, ['party.export', 'party.view'])], self::ofClass($recorded, PublicEvent\RolePermissionsChanged::class));
    }

    #[Test]
    public function a_changed_role_holds_only_catalogued_permissions(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT)));

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Permission party.erase is in no module\'s catalogue');
        $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [self::permission('party.erase')], self::date(self::AT)));
    }

    #[Test]
    public function a_role_no_account_holds_is_removed_and_may_be_defined_again(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT)));
        $ecotone->getRecordedEvents();

        $roles->remove(new RemoveRole(RoleName::of('auditor'), self::date(self::AT)));
        $roles->remove(new RemoveRole(RoleName::of('auditor'), self::date(self::AT)));
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.export')], self::date(self::AT)));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals([new RoleRemoved(RoleName::of('auditor'), self::date(self::AT))], self::ofClass($recorded, RoleRemoved::class), 'a removed role is not removed twice');
        self::assertEquals([new PublicEvent\RoleRemoved('auditor', 2)], self::ofClass($recorded, PublicEvent\RoleRemoved::class));
        self::assertEquals([new PublicEvent\RoleDefined('auditor', 3, ['party.export'])], self::ofClass($recorded, PublicEvent\RoleDefined::class));
    }

    #[Test]
    public function the_permissions_of_a_removed_role_are_not_changed(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT)));
        $roles->remove(new RemoveRole(RoleName::of('auditor'), self::date(self::AT)));

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Role auditor is not defined');
        $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [self::permission('party.export')], self::date(self::AT)));
    }

    #[Test]
    public function a_role_an_account_holds_is_not_removed_until_its_grants_are_revoked(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $accounts = AccessTestSupport::accounts($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT)));
        $accounts->registerOnSignIn($signIn = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), self::date(self::AT)));
        $accounts->grant(new GrantRole($signIn->accountId, Grant::everywhere(RoleName::of('auditor')), self::date(self::AT)));

        AccessTestSupport::assertRefused(static fn() => $roles->remove(new RemoveRole(RoleName::of('auditor'), self::date(self::AT))), 'Role auditor is granted; revoke its grants first');
        $accounts->revoke(new RevokeRole($signIn->accountId, Grant::everywhere(RoleName::of('auditor')), self::date(self::AT)));
        $ecotone->getRecordedEvents();
        $roles->remove(new RemoveRole(RoleName::of('auditor'), self::date(self::AT)));

        self::assertCount(1, self::ofClass($ecotone->getRecordedEvents(), RoleRemoved::class));
    }

    #[Test]
    public function a_shipped_role_is_never_removed(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        AccessTestSupport::catalogues($ecotone)->replace(AccessPermissions::catalogue(self::date(self::AT)));

        $this->expectException(AccessRefused::class);
        $this->expectExceptionMessage('Role administrator is shipped with Access and is never removed');
        AccessTestSupport::roles($ecotone)->remove(new RemoveRole(RoleName::of(RoleName::ADMINISTRATOR), self::date(self::AT)));
    }

    #[Test]
    public function an_account_puts_into_a_role_only_permissions_it_holds_everywhere(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('viewer-of-parties'), [self::permission('party.view')], self::date(self::AT)));
        $roles->define(new DefineRole(RoleName::of('exporter'), [self::permission('party.export')], self::date(self::AT)));
        $anna = self::holding($ecotone, Grant::everywhere(RoleName::of('viewer-of-parties')), Grant::on(RoleName::of('exporter'), Resource::of(ResourceKind::of('party'), 'acme')));

        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view')], self::date(self::AT), $anna));

        $refused = \sprintf('Account %s may not put party.export into a role: it does not hold them everywhere', $anna);
        AccessTestSupport::assertRefused(static fn() => $roles->define(new DefineRole(RoleName::of('reporter'), [self::permission('party.view'), self::permission('party.export')], self::date(self::AT), $anna)), $refused);
        AccessTestSupport::assertRefused(static fn() => $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [self::permission('party.view'), self::permission('party.export')], self::date(self::AT), $anna)), $refused);
        AccessTestSupport::assertRefused(static fn() => $roles->changePermissions(new ChangeRolePermissions(RoleName::of('viewer-of-parties'), [self::permission('party.view'), self::permission('party.export')], self::date(self::AT), $anna)), $refused);
    }

    /** Only what is added is held by the account changing a role: taking away what it does not hold escalates nothing. */
    #[Test]
    public function an_account_takes_from_a_role_permissions_it_does_not_hold(): void
    {
        $ecotone = self::withPartyCatalogue();
        $roles = AccessTestSupport::roles($ecotone);
        $roles->define(new DefineRole(RoleName::of('auditor'), [self::permission('party.view'), self::permission('party.export')], self::date(self::AT)));
        $roles->define(new DefineRole(RoleName::of('viewer-of-parties'), [self::permission('party.view')], self::date(self::AT)));
        $anna = self::holding($ecotone, Grant::everywhere(RoleName::of('viewer-of-parties')));
        $ecotone->getRecordedEvents();

        $roles->changePermissions(new ChangeRolePermissions(RoleName::of('auditor'), [self::permission('party.export')], self::date(self::AT), $anna));

        self::assertEquals([new RolePermissionsChanged(RoleName::of('auditor'), [self::permission('party.export')], self::date(self::AT))], self::ofClass($ecotone->getRecordedEvents(), RolePermissionsChanged::class), 'party.export stays, though anna does not hold it');
    }

    #[Test]
    public function the_administrator_keeps_access_s_own_permissions(): void
    {
        $ecotone = self::withPartyCatalogue();
        AccessTestSupport::catalogues($ecotone)->replace(AccessPermissions::catalogue(self::date(self::AT)));
        $roles = AccessTestSupport::roles($ecotone);
        $administrator = RoleName::of(RoleName::ADMINISTRATOR);
        $refused = 'Role administrator keeps access.manage_accounts and access.grant, which administer Access';

        foreach ([[AccessPermissions::GRANT, 'party.view'], [AccessPermissions::MANAGE_ACCOUNTS, 'party.view'], ['party.view']] as $permissions) {
            AccessTestSupport::assertRefused(static fn() => $roles->changePermissions(new ChangeRolePermissions($administrator, array_map(self::permission(...), $permissions), self::date(self::AT))), $refused);
        }
        $ecotone->getRecordedEvents();
        $roles->changePermissions(new ChangeRolePermissions($administrator, array_map(self::permission(...), [AccessPermissions::GRANT, AccessPermissions::MANAGE_ACCOUNTS, 'party.view']), self::date(self::AT)));

        self::assertCount(1, self::ofClass($ecotone->getRecordedEvents(), RolePermissionsChanged::class));
    }

    /** An account registered at the test issuer, holding the grants. */
    private static function holding(FlowTestSupport $ecotone, Grant ...$grants): AccountId
    {
        $accounts = AccessTestSupport::accounts($ecotone);
        $accounts->registerOnSignIn($signIn = new RegisterOnSignIn(Issuer::of(AccessTestSupport::ISSUER), Subject::of('anna'), self::date(self::AT)));
        foreach ($grants as $grant) {
            $accounts->grant(new GrantRole($signIn->accountId, $grant, self::date(self::AT)));
        }

        return $signIn->accountId;
    }

    private static function withPartyCatalogue(): FlowTestSupport
    {
        $ecotone = AccessTestSupport::bootstrap();
        AccessTestSupport::catalogues($ecotone)->replace(new ReplacePermissionCatalogue(ModuleName::of('party'), [
            new CataloguedPermission(self::permission('party.view'), 'See parties'),
            new CataloguedPermission(self::permission('party.export'), 'Export parties'),
        ], self::date(self::AT)));
        $ecotone->getRecordedEvents();

        return $ecotone;
    }

    private static function permission(string $name): Permission
    {
        return Permission::of($name);
    }

    /**
     * @template T of object
     *
     * @param list<object>    $events
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function ofClass(array $events, string $class): array
    {
        return array_values(array_filter($events, static fn(object $event): bool => $event instanceof $class));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
