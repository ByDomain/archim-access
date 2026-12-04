<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;

/**
 * The issuer's provider sends the person a reset of their credentials; a machine client's are managed at the provider.
 */
final readonly class ResetCredentials
{
    public function __construct(
        public AccountId $accountId,
        public \DateTimeImmutable $requestedAt,
    ) {}
}
