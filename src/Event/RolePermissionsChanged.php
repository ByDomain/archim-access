<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The permissions the role holds from now on, all of them, by name. */
#[NamedEvent(self::NAME)]
final readonly class RolePermissionsChanged
{
    public const string NAME = 'access.role_permissions_changed';

    public function __construct(
        public RoleName $role,
        /** @var list<Permission> by name */
        public array $permissions,
        public \DateTimeImmutable $changedAt,
    ) {}
}
