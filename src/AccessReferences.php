<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;

/**
 * What Access's commands check outside the aggregate they change, read from its own records kept in the command's
 * transaction (`Infrastructure\ReadModel\DbalAccessReferences`): the parties it knows from Party's public events, the
 * roles defined, the grants given and the permissions in the modules' catalogues.
 */
interface AccessReferences
{
    /**
     * Registered in Party, as far as Access knows from Party's public events: a party registered a moment ago may not
     * be known yet.
     */
    public function isPartyKnown(PartyId $party): bool;

    public function isRoleDefined(RoleName $role): bool;

    /**
     * The account holds every permission of the grant's role, through its own grants: everywhere, or on the resource
     * the grant is scoped to. A role holding no permission is held by anyone.
     */
    public function holdsPermissionsOf(AccountId $account, Grant $grant): bool;

    /**
     * The account holds each of the permissions everywhere, through its own grants; an empty list is held by anyone.
     *
     * @param list<Permission> $permissions
     */
    public function holdsEverywhere(AccountId $account, array $permissions): bool;

    /** Some account holds a grant of the role, everywhere or on a resource. */
    public function isRoleGranted(RoleName $role): bool;

    /** In the catalogue of its module as it stands. */
    public function isPermissionCatalogued(Permission $permission): bool;

    /**
     * @param list<Permission> $permissions
     *
     * @return list<RoleName> the defined roles holding at least one of them, by name
     */
    public function rolesHolding(array $permissions): array;
}
