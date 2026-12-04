<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The account acts for `party` from now on, in place of the party it acted for, if any. */
#[NamedEvent(self::NAME)]
final readonly class AccountLinkedToParty
{
    public const string NAME = 'access.account_linked_to_party';

    public function __construct(
        public AccountId $accountId,
        public PartyId $party,
        public \DateTimeImmutable $linkedAt,
    ) {}
}
