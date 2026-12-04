<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Modelling\Attribute\NamedEvent;

/**
 * The account is denied everywhere until it is activated again; the provider disables its user, if Access manages it
 * there.
 */
#[NamedEvent(self::NAME)]
final readonly class AccountSuspended
{
    public const string NAME = 'access.account_suspended';

    public function __construct(
        public AccountId $accountId,
        public AccountKind $kind,
        public Issuer $issuer,
        public Subject $subject,
        public \DateTimeImmutable $suspendedAt,
    ) {}
}
