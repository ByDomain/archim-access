<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\AccountKind;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The provider sends the account's user a reset of their credentials. */
#[NamedEvent(self::NAME)]
final readonly class CredentialsResetRequested
{
    public const string NAME = 'access.credentials_reset_requested';

    public function __construct(
        public AccountId $accountId,
        public AccountKind $kind,
        public Issuer $issuer,
        public Subject $subject,
        public \DateTimeImmutable $requestedAt,
    ) {}
}
