<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/** A kind of resource a module's permissions can be scoped to (`party`, `channel`), named by the module. */
final readonly class ResourceKind implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Word::assert($name, 'a kind of resource');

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
