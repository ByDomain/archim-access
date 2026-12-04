<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Event\PermissionCatalogueReplaced;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\CommandBus;

/**
 * Carries a replaced catalogue to the roles, in the transaction of the replacement (ADR 0017): a permission new to the
 * module's catalogue joins its default roles (defining a shipped role the first time one is named), so a deployment's
 * later change to a role survives every deploy; a permission the catalogue no longer holds leaves every role holding
 * it, each of which then publishes its change.
 */
final class PermissionCatalogues
{
    #[EventHandler(listenTo: PermissionCatalogueReplaced::NAME, endpointId: 'access.permission_catalogue.carry_to_roles')]
    public function whenReplaced(PermissionCatalogueReplaced $event, #[Reference] CommandBus $commandBus, #[Reference] AccessReferences $references): void
    {
        foreach (self::byDefaultRole($event) as $role => $permissions) {
            $commandBus->sendWithRouting(AddPermissionsToRole::ROUTING, new AddPermissionsToRole(RoleName::of($role), $permissions, $event->publishedAt));
        }
        if ($event->dropped === []) {
            return;
        }
        foreach ($references->rolesHolding($event->dropped) as $role) {
            $commandBus->sendWithRouting(WithdrawPermissionsFromRole::ROUTING, new WithdrawPermissionsFromRole($role, $event->dropped, $event->publishedAt));
        }
    }

    /** @return array<string, list<Permission>> the added permissions by the name of their default role */
    private static function byDefaultRole(PermissionCatalogueReplaced $event): array
    {
        $added = Permissions::names($event->added);
        $byRole = [];
        foreach ($event->permissions as $permission) {
            if (!\in_array($permission->permission->name, $added, true)) {
                continue;
            }
            foreach ($permission->defaultRoles as $role) {
                $byRole[$role->name][] = $permission->permission;
            }
        }
        ksort($byRole);

        return $byRole;
    }
}
