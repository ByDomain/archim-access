<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Command;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;

/**
 * The account holds the grant (a defined role, everywhere or on a resource); a grant it holds stays as it is.
 *
 * An account granting it (`grantedBy`) grants only what it holds itself: every permission of the role, everywhere, or
 * on the resource the grant is scoped to. Without escalation, holding `access.grant` does not make an account an
 * administrator. `null` is the deployment itself (its configuration: the first administrator, its machine clients).
 */
final readonly class GrantRole
{
    public function __construct(
        public AccountId $accountId,
        public Grant $grant,
        public \DateTimeImmutable $grantedAt,
        public ?AccountId $grantedBy = null,
    ) {}
}
