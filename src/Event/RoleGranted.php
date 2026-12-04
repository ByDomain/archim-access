<?php

declare(strict_types=1);

namespace ArchIM\Access\Event;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Grant;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The account holds the grant: its role everywhere or on its resource. */
#[NamedEvent(self::NAME)]
final readonly class RoleGranted
{
    public const string NAME = 'access.role_granted';

    public function __construct(
        public AccountId $accountId,
        public Grant $grant,
        public \DateTimeImmutable $grantedAt,
    ) {}
}
