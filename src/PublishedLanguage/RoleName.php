<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/**
 * A role: a named set of permissions. Access ships `administrator`, `editor` and `viewer`, which a module's catalogue
 * names as the default roles of its permissions; a deployment changes them or defines its own (ADR 0017).
 */
final readonly class RoleName implements \Stringable
{
    public const string ADMINISTRATOR = 'administrator';
    public const string EDITOR = 'editor';
    public const string VIEWER = 'viewer';
    public const array SHIPPED = [self::ADMINISTRATOR, self::EDITOR, self::VIEWER];

    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Word::assert($name, 'a role');

        return new self($name);
    }

    public function isShipped(): bool
    {
        return \in_array($this->name, self::SHIPPED, true);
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
