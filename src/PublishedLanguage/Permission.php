<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Assert\Assertion;

/**
 * What a module lets an account do, named by the module (`party.view`, `party.manage`): the module's name, a dot, and
 * lowercase words joined by underscores. The module's voters decide with it; Access only keeps which roles hold it.
 */
final readonly class Permission implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Assertion::regex($name, '/^[a-z][a-z0-9]*(-[a-z0-9]+)*\.[a-z][a-z0-9]*(_[a-z0-9]+)*$/D', \sprintf('"%s" is not a permission: a module and an action, such as party.view', $name));
        Assertion::maxLength($name, 128, 'A permission has at most 128 characters');

        return new self($name);
    }

    public function module(): ModuleName
    {
        return ModuleName::of(strstr($this->name, '.', true) ?: '');
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
