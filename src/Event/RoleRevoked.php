<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The account no longer holds the grant. */
#[NamedEvent(self::NAME)]
final readonly class RoleRevoked
{
    public const string NAME = 'access.role_revoked';

    public function __construct(
        public AccountId $accountId,
        public Grant $grant,
        public \DateTimeImmutable $revokedAt,
    ) {}
}
