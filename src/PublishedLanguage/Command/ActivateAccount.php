<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;

/** The account acts, after awaiting activation or a suspension; an active account stays as it is. */
final readonly class ActivateAccount
{
    public function __construct(
        public AccountId $accountId,
        public \DateTimeImmutable $activatedAt,
    ) {}
}
