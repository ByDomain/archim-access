<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * An account, derived from the issuer and the subject that sign in with it (a name-based UUID, version 5): the same
 * issuer and subject always give the same account, so one sign-in never yields two accounts and no lookup is needed to
 * find it. Never change the namespace: every account already registered holds an id derived with it.
 */
final readonly class AccountId implements \Stringable
{
    private const string NAMESPACE = '5d0b6c2e-8f3a-4b1e-9a7d-2c4e6f8a0b13';

    public function __construct(public UuidInterface $value) {}

    public static function of(Issuer $issuer, Subject $subject): self
    {
        return new self(Uuid::uuid5(self::NAMESPACE, $issuer->value . "\n" . $subject->value));
    }

    public static function ofString(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public function __toString(): string
    {
        return $this->value->toString();
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
