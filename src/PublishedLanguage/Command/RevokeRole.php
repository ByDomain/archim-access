<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;

/** The account no longer holds the grant; a grant it does not hold changes nothing. */
final readonly class RevokeRole
{
    public function __construct(
        public AccountId $accountId,
        public Grant $grant,
        public \DateTimeImmutable $revokedAt,
    ) {}
}
