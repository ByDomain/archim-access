<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;

/** The account is denied everywhere until it is activated again; a suspended account stays as it is. */
final readonly class SuspendAccount
{
    public function __construct(
        public AccountId $accountId,
        public \DateTimeImmutable $suspendedAt,
    ) {}
}
