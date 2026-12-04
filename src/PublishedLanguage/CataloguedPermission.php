<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Assert\Assertion;

/**
 * A permission as its module declares it in its catalogue: what it lets an account do (for user interfaces), the
 * shipped roles it belongs to by default and the kinds of resource a grant of it can be scoped to (none: only
 * everywhere).
 */
final readonly class CataloguedPermission
{
    /** @var list<RoleName> */
    public array $defaultRoles;

    /** @var list<ResourceKind> */
    public array $resourceKinds;

    /**
     * @param list<RoleName>     $defaultRoles  shipped roles only
     * @param list<ResourceKind> $resourceKinds
     */
    public function __construct(
        public Permission $permission,
        public string $description,
        array $defaultRoles = [],
        array $resourceKinds = [],
    ) {
        Assertion::notBlank($description, \sprintf('Permission %s has a description', $permission));
        Assertion::maxLength($description, 500, \sprintf('The description of permission %s has at most 500 characters', $permission));
        foreach ($defaultRoles as $role) {
            Assertion::true($role->isShipped(), \sprintf('Permission %s names %s as a default role; only the shipped roles (%s) are', $permission, $role, implode(', ', RoleName::SHIPPED)));
        }
        $this->defaultRoles = self::unique($defaultRoles);
        $this->resourceKinds = self::unique($resourceKinds);
    }

    /**
     * @template T of RoleName|ResourceKind
     *
     * @param list<T> $values
     *
     * @return list<T> without repetitions, by name
     */
    private static function unique(array $values): array
    {
        $unique = [];
        foreach ($values as $value) {
            $unique[$value->name] = $value;
        }
        ksort($unique);

        return array_values($unique);
    }
}
