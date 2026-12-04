<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Modelling\Attribute\NamedEvent;

/** A role with its permissions, by name; also a role defined again after it was removed. */
#[NamedEvent(self::NAME)]
final readonly class RoleDefined
{
    public const string NAME = 'access.role_defined';

    public function __construct(
        public RoleName $role,
        /** @var list<Permission> by name */
        public array $permissions,
        public \DateTimeImmutable $definedAt,
    ) {}
}
