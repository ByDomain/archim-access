<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use ArchIM\Access\PublishedLanguage\Command\ChangeRolePermissions;
use ArchIM\Access\PublishedLanguage\Command\DefineRole;
use ArchIM\Access\PublishedLanguage\Command\RemoveRole;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Roles, named sets of the modules' permissions. Read them from `AccessQueriesGateway`. `#[DbalTransaction]`, as every
 * gateway; a command Access does not carry out throws `Exception\AccessRefused`.
 */
#[DbalTransaction]
interface RoleGateway
{
    final public const string DEFINE = 'access.role.define';
    final public const string CHANGE_PERMISSIONS = 'access.role.change_permissions';
    final public const string REMOVE = 'access.role.remove';

    #[BusinessMethod(self::DEFINE)]
    public function define(#[Payload] DefineRole $command): void;

    #[BusinessMethod(self::CHANGE_PERMISSIONS)]
    public function changePermissions(#[Payload] ChangeRolePermissions $command): void;

    #[BusinessMethod(self::REMOVE)]
    public function remove(#[Payload] RemoveRole $command): void;
}
