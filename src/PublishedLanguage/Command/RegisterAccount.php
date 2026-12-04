<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Subject;

/**
 * An administrator registers the subject of a trusted issuer: a person or a machine client, active at once, acting
 * for `party` when given (a known party). Registering it again with the same data activates it if it awaits activation
 * since its first sign-in, and otherwise changes nothing; a suspended account stays suspended.
 */
final readonly class RegisterAccount
{
    public AccountId $accountId;

    public function __construct(
        public Issuer $issuer,
        public Subject $subject,
        public AccountKind $kind,
        public \DateTimeImmutable $registeredAt,
        public ?PartyId $party = null,
    ) {
        $this->accountId = AccountId::of($issuer, $subject);
    }
}
