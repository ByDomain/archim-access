<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/**
 * A role given to an account, everywhere (`resource` null) or for one resource ("editor of this channel"). The module
 * that owns the resource decides with it; Access does not check that the role's permissions can be scoped to the kind.
 */
final readonly class Grant implements \Stringable
{
    private function __construct(
        public RoleName $role,
        public ?Resource $resource,
    ) {}

    public static function everywhere(RoleName $role): self
    {
        return new self($role, null);
    }

    public static function on(RoleName $role, Resource $resource): self
    {
        return new self($role, $resource);
    }

    public static function of(RoleName $role, ?Resource $resource): self
    {
        return new self($role, $resource);
    }

    public function equals(self $other): bool
    {
        return $this->role->equals($other->role)
            && ($this->resource === null ? $other->resource === null : $other->resource !== null && $this->resource->equals($other->resource));
    }

    public function __toString(): string
    {
        return $this->role . ($this->resource === null ? '' : ' on ' . $this->resource);
    }
}
