<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/** A module whose permissions Access knows from its catalogue (`party`, `product`, `access`). */
final readonly class ModuleName implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Word::assert($name, 'a module');

        return new self($name);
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
