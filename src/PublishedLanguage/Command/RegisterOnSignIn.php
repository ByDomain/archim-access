<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;

/**
 * A person signed in at a trusted issuer (just-in-time registration, ADR 0017): an unknown subject gets an account,
 * awaiting activation unless the issuer activates its accounts at once; a known one changes nothing.
 */
final readonly class RegisterOnSignIn
{
    public AccountId $accountId;

    public function __construct(
        public Issuer $issuer,
        public Subject $subject,
        public \DateTimeImmutable $signedInAt,
    ) {
        $this->accountId = AccountId::of($issuer, $subject);
    }
}
