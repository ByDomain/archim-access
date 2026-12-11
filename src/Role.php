<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Event\RoleDefined;
use ArchIM\Access\Event\RolePermissionsChanged;
use ArchIM\Access\Event\RoleRemoved;
use ArchIM\Access\PublishedLanguage\AccessPermissions;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Command\ChangeRolePermissions;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\RemoveRole;
use ArchIM\Access\PublishedLanguage\Exception\AccessRefused;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleGateway;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * A role: a named set of permissions from the modules' catalogues (ADR 0017). The shipped roles (`administrator`,
 * `editor`, `viewer`) are defined by the first catalogue that names them as a default role, and are never removed; a
 * deployment changes their permissions or defines roles of its own. A removed role may be defined again.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Role
{
    use WithAggregateVersioning;

    public const string STREAM = 'access_role';
    public const string AGGREGATE_TYPE = 'access_role';

    #[Identifier]
    private RoleName $role;

    /** @var list<Permission> by name */
    private array $permissions;

    private bool $defined;

    /** @return list<object> */
    #[CommandHandler(RoleGateway::DEFINE)]
    public static function define(#[Payload] DefineRole $command, #[Reference] AccessReferences $references): array
    {
        self::assertCatalogued($command->permissions, $references);
        self::assertAdministersAccess($command->role, $command->permissions);
        self::assertHeld($command->definedBy, $command->permissions, $references);

        return [new RoleDefined($command->role, Permissions::set($command->permissions), Utc::of($command->definedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(RoleGateway::DEFINE)]
    public function defineAgain(#[Payload] DefineRole $command, #[Reference] AccessReferences $references): array
    {
        if (!$this->defined) {
            return self::define($command, $references);
        }
        if (!Permissions::same($command->permissions, $this->permissions)) {
            throw new AccessRefused(\sprintf('Role %s is already defined with other permissions', $this->role));
        }

        return [];
    }

    /** @return list<object> */
    #[CommandHandler(RoleGateway::CHANGE_PERMISSIONS)]
    public function changePermissions(#[Payload] ChangeRolePermissions $command, #[Reference] AccessReferences $references): array
    {
        $this->assertDefined();
        if (Permissions::same($command->permissions, $this->permissions)) {
            return [];
        }
        self::assertCatalogued($command->permissions, $references);
        self::assertAdministersAccess($this->role, $command->permissions);
        self::assertHeld($command->changedBy, Permissions::without($command->permissions, $this->permissions), $references);

        return [new RolePermissionsChanged($this->role, Permissions::set($command->permissions), Utc::of($command->changedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(RoleGateway::REMOVE)]
    public function remove(#[Payload] RemoveRole $command, #[Reference] AccessReferences $references): array
    {
        if (!$this->defined) {
            return [];
        }
        if ($this->role->isShipped()) {
            throw new AccessRefused(\sprintf('Role %s is shipped with Access and is never removed', $this->role));
        }
        if ($references->isRoleGranted($this->role)) {
            throw new AccessRefused(\sprintf('Role %s is granted; revoke its grants first', $this->role));
        }

        return [new RoleRemoved($this->role, Utc::of($command->removedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AddPermissionsToRole::ROUTING)]
    public static function defineWith(#[Payload] AddPermissionsToRole $command): array
    {
        return [new RoleDefined($command->role, Permissions::set($command->permissions), Utc::of($command->addedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(AddPermissionsToRole::ROUTING)]
    public function addPermissions(#[Payload] AddPermissionsToRole $command): array
    {
        if (!$this->defined) {
            return self::defineWith($command);
        }
        $permissions = Permissions::set([...$this->permissions, ...$command->permissions]);
        if (Permissions::same($permissions, $this->permissions)) {
            return [];
        }

        return [new RolePermissionsChanged($this->role, $permissions, Utc::of($command->addedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(WithdrawPermissionsFromRole::ROUTING)]
    public function withdrawPermissions(#[Payload] WithdrawPermissionsFromRole $command): array
    {
        $permissions = Permissions::without($this->permissions, $command->permissions);
        if (!$this->defined || Permissions::same($permissions, $this->permissions)) {
            return [];
        }

        return [new RolePermissionsChanged($this->role, $permissions, Utc::of($command->withdrawnAt))];
    }

    public function isDefined(): bool
    {
        return $this->defined;
    }

    /** @return list<Permission> by name */
    public function permissions(): array
    {
        return $this->permissions;
    }

    #[EventSourcingHandler]
    public function applyRoleDefined(RoleDefined $event): void
    {
        $this->role = $event->role;
        $this->permissions = $event->permissions;
        $this->defined = true;
    }

    #[EventSourcingHandler]
    public function applyRolePermissionsChanged(RolePermissionsChanged $event): void
    {
        $this->permissions = $event->permissions;
    }

    #[EventSourcingHandler]
    public function applyRoleRemoved(RoleRemoved $event): void
    {
        $this->permissions = [];
        $this->defined = false;
    }

    private function assertDefined(): void
    {
        if (!$this->defined) {
            throw new AccessRefused(\sprintf('Role %s is not defined', $this->role));
        }
    }

    /**
     * The shipped administrator keeps Access's own permissions, so that the role that administers Access never loses
     * the permissions to do it.
     *
     * @param list<Permission> $permissions
     */
    private static function assertAdministersAccess(RoleName $role, array $permissions): void
    {
        if ($role->name !== RoleName::ADMINISTRATOR) {
            return;
        }
        $names = Permissions::names($permissions);
        if (!\in_array(AccessPermissions::MANAGE_ACCOUNTS, $names, true) || !\in_array(AccessPermissions::GRANT, $names, true)) {
            throw new AccessRefused(\sprintf('Role %s keeps %s and %s, which administer Access', $role, AccessPermissions::MANAGE_ACCOUNTS, AccessPermissions::GRANT));
        }
    }

    /**
     * An account puts into a role only permissions it holds itself, everywhere: otherwise it would grant itself, through
     * a role it holds, what it does not hold.
     *
     * @param list<Permission> $permissions
     */
    private static function assertHeld(?AccountId $account, array $permissions, AccessReferences $references): void
    {
        if ($account === null || $references->holdsEverywhere($account, $permissions)) {
            return;
        }
        $lacking = array_values(array_filter($permissions, static fn(Permission $permission): bool => !$references->holdsEverywhere($account, [$permission])));

        throw new AccessRefused(\sprintf('Account %s may not put %s into a role: it does not hold them everywhere', $account, implode(', ', Permissions::names(Permissions::set($lacking)))));
    }

    /** @param list<Permission> $permissions */
    private static function assertCatalogued(array $permissions, AccessReferences $references): void
    {
        foreach ($permissions as $permission) {
            if (!$references->isPermissionCatalogued($permission)) {
                throw new AccessRefused(\sprintf('Permission %s is in no module\'s catalogue', $permission));
            }
        }
    }
}
