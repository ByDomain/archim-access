<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;

/** The account holds the grant (a defined role, everywhere or on a resource); a grant it holds stays as it is. */
final readonly class GrantRole
{
    public function __construct(
        public AccountId $accountId,
        public Grant $grant,
        public \DateTimeImmutable $grantedAt,
    ) {}
}
