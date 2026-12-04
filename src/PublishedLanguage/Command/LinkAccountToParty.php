<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\PartyId;

/** The account acts for `party` (a known party) from now on. */
final readonly class LinkAccountToParty
{
    public function __construct(
        public AccountId $accountId,
        public PartyId $party,
        public \DateTimeImmutable $linkedAt,
    ) {}
}
