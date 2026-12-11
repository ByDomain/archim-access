<?php

declare(strict_types=1);

namespace ArchIM\Access\Fixtures;

use ArchIM\Access\AccessReferences;
use ArchIM\Access\Event\PermissionCatalogueReplaced;
use ArchIM\Access\Event\RoleDefined;
use ArchIM\Access\Event\RoleGranted;
use ArchIM\Access\Event\RolePermissionsChanged;
use ArchIM\Access\Event\RoleRemoved;
use ArchIM\Access\Event\RoleRevoked;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * `AccessReferences` for the model tests, kept as the read models are: from Access's own events, in the command's
 * flow. The parties Party registered are told by the test (`know()`).
 */
final class InMemoryAccessReferences implements AccessReferences
{
    /** @var array<string, true> */
    private array $parties = [];

    /** @var array<string, list<string>> permissions by role */
    private array $roles = [];

    /** @var array<string, int> grants by role */
    private array $grants = [];

    /** @var array<string, list<Grant>> grants by account */
    private array $held = [];

    /** @var array<string, list<string>> permissions by module */
    private array $catalogues = [];

    public function know(PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            $this->parties[(string) $party] = true;
        }
    }

    public function isPartyKnown(PartyId $party): bool
    {
        return isset($this->parties[(string) $party]);
    }

    public function isRoleDefined(RoleName $role): bool
    {
        return isset($this->roles[$role->name]);
    }

    public function holdsPermissionsOf(AccountId $account, Grant $grant): bool
    {
        return array_all($this->roles[$grant->role->name] ?? [], fn(string $wanted): bool => array_any(
            $this->held[(string) $account] ?? [],
            fn(Grant $held): bool => \in_array($wanted, $this->roles[$held->role->name] ?? [], true)
                && ($held->resource === null || ($grant->resource !== null && $held->resource->equals($grant->resource))),
        ));
    }

    public function holdsEverywhere(AccountId $account, array $permissions): bool
    {
        return array_all($permissions, fn(Permission $wanted): bool => array_any(
            $this->held[(string) $account] ?? [],
            fn(Grant $held): bool => $held->resource === null && \in_array($wanted->name, $this->roles[$held->role->name] ?? [], true),
        ));
    }

    public function isRoleGranted(RoleName $role): bool
    {
        return ($this->grants[$role->name] ?? 0) > 0;
    }

    public function isPermissionCatalogued(Permission $permission): bool
    {
        return array_any($this->catalogues, static fn(array $held): bool => \in_array($permission->name, $held, true));
    }

    public function rolesHolding(array $permissions): array
    {
        $names = array_map(static fn(Permission $permission): string => $permission->name, $permissions);
        $roles = array_keys(array_filter($this->roles, static fn(array $held): bool => array_intersect($held, $names) !== []));
        sort($roles);

        return array_map(static fn(string $role): RoleName => RoleName::of($role), $roles);
    }

    #[EventHandler]
    public function whenRoleDefined(RoleDefined $event): void
    {
        $this->roles[$event->role->name] = array_map(static fn(Permission $permission): string => $permission->name, $event->permissions);
    }

    #[EventHandler]
    public function whenRolePermissionsChanged(RolePermissionsChanged $event): void
    {
        $this->roles[$event->role->name] = array_map(static fn(Permission $permission): string => $permission->name, $event->permissions);
    }

    #[EventHandler]
    public function whenRoleRemoved(RoleRemoved $event): void
    {
        unset($this->roles[$event->role->name]);
    }

    #[EventHandler]
    public function whenRoleGranted(RoleGranted $event): void
    {
        $this->grants[$event->grant->role->name] = ($this->grants[$event->grant->role->name] ?? 0) + 1;
        $this->held[(string) $event->accountId][] = $event->grant;
    }

    #[EventHandler]
    public function whenRoleRevoked(RoleRevoked $event): void
    {
        --$this->grants[$event->grant->role->name];
        $this->held[(string) $event->accountId] = array_values(array_filter($this->held[(string) $event->accountId] ?? [], static fn(Grant $held): bool => !$held->equals($event->grant)));
    }

    #[EventHandler]
    public function whenPermissionCatalogueReplaced(PermissionCatalogueReplaced $event): void
    {
        $this->catalogues[$event->module->name] = array_map(static fn($permission): string => $permission->permission->name, $event->permissions);
    }
}
