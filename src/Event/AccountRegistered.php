<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Modelling\Attribute\NamedEvent;

/** An account for the subject of the issuer, of its kind, in its first status; `party` when registered for one. */
#[NamedEvent(self::NAME)]
final readonly class AccountRegistered
{
    public const string NAME = 'access.account_registered';

    public function __construct(
        public AccountId $accountId,
        public AccountKind $kind,
        public Issuer $issuer,
        public Subject $subject,
        public AccountStatus $status,
        public ?PartyId $party,
        public \DateTimeImmutable $registeredAt,
    ) {}
}
