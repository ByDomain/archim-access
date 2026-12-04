<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Assert\Assertion;

/** One resource a grant is scoped to: its kind and its id in the module that owns it ("may manage this party"). */
final readonly class Resource implements \Stringable
{
    private function __construct(
        public ResourceKind $kind,
        public string $id,
    ) {}

    public static function of(ResourceKind $kind, string $id): self
    {
        Assertion::notBlank($id, 'A resource has an id');
        Assertion::maxLength($id, 255, 'The id of a resource has at most 255 characters');

        return new self($kind, $id);
    }

    public function __toString(): string
    {
        return $this->kind . ':' . $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->kind->equals($other->kind) && $this->id === $other->id;
    }

    /** @return array{kind: string, id: string} */
    public function toArray(): array
    {
        return ['kind' => $this->kind->name, 'id' => $this->id];
    }

    /** @param array{kind: string, id: string} $resource */
    public static function fromArray(array $resource): self
    {
        return self::of(ResourceKind::of($resource['kind']), $resource['id']);
    }
}
