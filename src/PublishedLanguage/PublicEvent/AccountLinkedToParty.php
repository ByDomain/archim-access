<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * The account `id` acts for `party` (a party id from Party) from now on, in place of the party it acted for, if any.
 */
final readonly class AccountLinkedToParty implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.account_linked_to_party';

    public function __construct(
        public string $id,
        public int $version,
        public string $party,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
