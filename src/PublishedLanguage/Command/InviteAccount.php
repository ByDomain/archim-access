<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\PartyId;
use Assert\Assertion;

/**
 * An administrator invites a person: the issuer's provider directory creates or finds the user with `email` and
 * sends the invitation, and Access registers the subject it answers, active, acting for `party` when given. The
 * address goes to the provider only; Access never keeps it. A person who signed in first, awaiting activation, is
 * activated.
 */
final readonly class InviteAccount
{
    public function __construct(
        public Issuer $issuer,
        #[\SensitiveParameter]
        public string $email,
        public \DateTimeImmutable $invitedAt,
        public ?PartyId $party = null,
    ) {
        Assertion::email($email, 'An invitation is sent to an email address');
    }
}
