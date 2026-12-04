<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Assert\Assertion;

/**
 * The OpenID Connect provider that proved who signed in: the `iss` claim of its tokens, an HTTPS URL as the provider
 * publishes it (`http` only for a local provider). Compared as written, since OpenID Connect compares issuers exactly.
 */
final readonly class Issuer implements \Stringable
{
    private function __construct(public string $value) {}

    public static function of(string $value): self
    {
        Assertion::maxLength($value, 255, 'An issuer has at most 255 characters');
        Assertion::regex($value, '#^https?://[^\s]+$#D', \sprintf('An issuer is the URL of an OpenID Connect provider, got "%s"', $value));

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
