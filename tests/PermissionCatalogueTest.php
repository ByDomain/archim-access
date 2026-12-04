<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Event\PermissionCatalogueReplaced;
use ArchIM\Access\Event\RoleDefined;
use ArchIM\Access\Event\RolePermissionsChanged;
use ArchIM\Access\PublishedLanguage\AccessPermissions;
use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Command\ChangeRolePermissions;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\PublicEvent;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PermissionCatalogueTest extends TestCase
{
    private const string FIRST_DEPLOY = '2026-12-04T09:00:00+00:00';
    private const string SECOND_DEPLOY = '2026-12-05T09:00:00+00:00';

    #[Test]
    public function the_first_catalogue_of_a_module_defines_the_shipped_roles_it_names_with_its_permissions(): void
    {
        $ecotone = AccessTestSupport::bootstrap();

        self::replace($ecotone, self::FIRST_DEPLOY, self::view(), self::manage());

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals(
            [new PermissionCatalogueReplaced(ModuleName::of('party'), [self::manage(), self::view()], [Permission::of('party.manage'), Permission::of('party.view')], [], self::date(self::FIRST_DEPLOY))],
            self::ofClass($recorded, PermissionCatalogueReplaced::class),
        );
        self::assertEquals(
            [
                new RoleDefined(RoleName::of('administrator'), [Permission::of('party.manage'), Permission::of('party.view')], self::date(self::FIRST_DEPLOY)),
                new RoleDefined(RoleName::of('editor'), [Permission::of('party.manage'), Permission::of('party.view')], self::date(self::FIRST_DEPLOY)),
                new RoleDefined(RoleName::of('viewer'), [Permission::of('party.view')], self::date(self::FIRST_DEPLOY)),
            ],
            self::ofClass($recorded, RoleDefined::class),
        );
        self::assertEquals(
            [new PublicEvent\RoleDefined('administrator', 1, ['party.manage', 'party.view']), new PublicEvent\RoleDefined('editor', 1, ['party.manage', 'party.view']), new PublicEvent\RoleDefined('viewer', 1, ['party.view'])],
            self::ofClass($recorded, PublicEvent\RoleDefined::class),
        );
    }

    #[Test]
    public function a_permission_new_to_a_module_joins_its_default_roles_already_defined(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        self::replace($ecotone, self::FIRST_DEPLOY, self::archive(), self::view());
        AccessTestSupport::catalogues($ecotone)->replace(AccessPermissions::catalogue(self::date(self::FIRST_DEPLOY)));
        $ecotone->getRecordedEvents();

        self::replace($ecotone, self::SECOND_DEPLOY, self::archive(), self::view(), self::manage());

        $recorded = $ecotone->getRecordedEvents();
        self::assertSame([], self::ofClass($recorded, RoleDefined::class));
        self::assertEquals(
            [
                new RolePermissionsChanged(RoleName::of('administrator'), [Permission::of(AccessPermissions::GRANT), Permission::of(AccessPermissions::MANAGE_ACCOUNTS), Permission::of('party.archive'), Permission::of('party.manage'), Permission::of('party.view')], self::date(self::SECOND_DEPLOY)),
                new RolePermissionsChanged(RoleName::of('editor'), [Permission::of('party.manage'), Permission::of('party.view')], self::date(self::SECOND_DEPLOY)),
            ],
            self::ofClass($recorded, RolePermissionsChanged::class),
            'the viewer holds what it held; a permission held before, listed first, changes no role',
        );
    }

    #[Test]
    public function a_deployment_s_change_to_a_role_survives_the_next_deploy(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        self::replace($ecotone, self::FIRST_DEPLOY, self::view(), self::manage());
        AccessTestSupport::roles($ecotone)->changePermissions(new ChangeRolePermissions(RoleName::of('editor'), [Permission::of('party.view')], self::date(self::FIRST_DEPLOY)));
        $ecotone->getRecordedEvents();

        self::replace($ecotone, self::SECOND_DEPLOY, self::view(), self::manage());

        $recorded = $ecotone->getRecordedEvents();
        self::assertCount(1, self::ofClass($recorded, PermissionCatalogueReplaced::class), 'recorded, so an older one delivered late is recognised');
        self::assertSame([], self::ofClass($recorded, RolePermissionsChanged::class));
        self::assertEquals([Permission::of('party.view')], $ecotone->getAggregate(Role::class, RoleName::of('editor'))->permissions());
    }

    #[Test]
    public function a_permission_no_longer_in_the_catalogue_leaves_every_role_holding_it(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        self::replace($ecotone, self::FIRST_DEPLOY, self::view(), self::manage());
        AccessTestSupport::roles($ecotone)->define(new DefineRole(RoleName::of('auditor'), [Permission::of('party.manage')], self::date(self::FIRST_DEPLOY)));
        $ecotone->getRecordedEvents();

        self::replace($ecotone, self::SECOND_DEPLOY, self::view());

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals([Permission::of('party.manage')], self::ofClass($recorded, PermissionCatalogueReplaced::class)[0]->dropped);
        self::assertEquals(
            [
                new RolePermissionsChanged(RoleName::of('administrator'), [Permission::of('party.view')], self::date(self::SECOND_DEPLOY)),
                new RolePermissionsChanged(RoleName::of('auditor'), [], self::date(self::SECOND_DEPLOY)),
                new RolePermissionsChanged(RoleName::of('editor'), [Permission::of('party.view')], self::date(self::SECOND_DEPLOY)),
            ],
            self::ofClass($recorded, RolePermissionsChanged::class),
            'the viewer never held it',
        );
        self::assertEquals(
            [new PublicEvent\RolePermissionsChanged('administrator', 2, ['party.view']), new PublicEvent\RolePermissionsChanged('auditor', 2, []), new PublicEvent\RolePermissionsChanged('editor', 2, ['party.view'])],
            self::ofClass($recorded, PublicEvent\RolePermissionsChanged::class),
        );
    }

    #[Test]
    public function carrying_a_catalogue_to_a_role_again_changes_nothing(): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        self::replace($ecotone, self::FIRST_DEPLOY, self::view(), self::manage());
        $ecotone->getRecordedEvents();

        $ecotone->sendCommandWithRoutingKey(AddPermissionsToRole::ROUTING, new AddPermissionsToRole(RoleName::of('editor'), [Permission::of('party.view')], self::date(self::SECOND_DEPLOY)));
        $ecotone->sendCommandWithRoutingKey(WithdrawPermissionsFromRole::ROUTING, new WithdrawPermissionsFromRole(RoleName::of('viewer'), [Permission::of('party.manage')], self::date(self::SECOND_DEPLOY)));

        self::assertSame([], $ecotone->getRecordedEvents(), 'a repeated delivery: the editor holds it already, the viewer never held it');
    }

    /** @return iterable<string, array{string}> */
    public static function not_newer_provider(): iterable
    {
        yield 'the same deploy again' => [self::SECOND_DEPLOY];
        yield 'an older deploy delivered late' => [self::FIRST_DEPLOY];
        yield 'the same deploy at another offset' => ['2026-12-05T10:00:00+01:00'];
    }

    #[Test]
    #[DataProvider('not_newer_provider')]
    public function a_catalogue_published_no_later_than_the_one_held_changes_nothing(string $publishedAt): void
    {
        $ecotone = AccessTestSupport::bootstrap();
        self::replace($ecotone, self::SECOND_DEPLOY, self::view(), self::manage());
        $ecotone->getRecordedEvents();

        self::replace($ecotone, $publishedAt, self::view());

        self::assertSame([], $ecotone->getRecordedEvents());
        self::assertEquals([self::manage(), self::view()], $ecotone->getAggregate(PermissionCatalogue::class, ModuleName::of('party'))->permissions());
    }

    private static function replace(FlowTestSupport $ecotone, string $publishedAt, CataloguedPermission ...$permissions): void
    {
        AccessTestSupport::catalogues($ecotone)->replace(new ReplacePermissionCatalogue(ModuleName::of('party'), array_values($permissions), self::date($publishedAt)));
    }

    private static function view(): CataloguedPermission
    {
        return new CataloguedPermission(Permission::of('party.view'), 'See parties', [RoleName::of('viewer'), RoleName::of('editor'), RoleName::of('administrator')], [ResourceKind::of('party')]);
    }

    private static function archive(): CataloguedPermission
    {
        return new CataloguedPermission(Permission::of('party.archive'), 'Archive parties', [RoleName::of('administrator')]);
    }

    private static function manage(): CataloguedPermission
    {
        return new CataloguedPermission(Permission::of('party.manage'), 'Register parties and change them', [RoleName::of('editor'), RoleName::of('administrator')], [ResourceKind::of('party')]);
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
