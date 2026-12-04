<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The account acts, for the first time or again; the provider enables its user, if Access manages it there. */
#[NamedEvent(self::NAME)]
final readonly class AccountActivated
{
    public const string NAME = 'access.account_activated';

    public function __construct(
        public AccountId $accountId,
        public AccountKind $kind,
        public Issuer $issuer,
        public Subject $subject,
        public \DateTimeImmutable $activatedAt,
    ) {}
}
