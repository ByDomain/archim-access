<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Assert\Assertion;

/**
 * Who signed in, as the issuer knows them: the `sub` claim, unique and never reassigned within its issuer (OpenID
 * Connect Core 1.0, section 2). Opaque to Access: kept as written.
 */
final readonly class Subject implements \Stringable
{
    private function __construct(public string $value) {}

    public static function of(string $value): self
    {
        Assertion::notSame($value, '', 'A subject is not empty');
        Assertion::maxLength($value, 255, 'A subject has at most 255 characters');

        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
