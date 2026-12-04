<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

use ArchIM\Access\PublishedLanguage\AccountStatus;
use ArchIM\Access\PublishedLanguage\PartyId;
use Assert\Assertion;

/** Accounts in `status` and acting for `party`, when given; a page of at most `limit` from `offset`. */
final readonly class FindAccounts
{
    public function __construct(
        public ?AccountStatus $status = null,
        public ?PartyId $party = null,
        public int $limit = 100,
        public int $offset = 0,
    ) {
        Assertion::range($limit, 1, 500, 'A page holds 1 to 500 accounts');
        Assertion::min($offset, 0, 'A page starts at 0 or after');
    }
}
