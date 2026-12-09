<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\PublicEvent;

use ArchIM\Access\Account;
use ArchIM\Access\PublishedLanguage\RepublishablePublicEvents;
use ArchIM\Access\Role;
use ArchIM\Messaging\Republication\RepublishableHistory;

/**
 * Access's history for a module deployed after it published (ADR 0010): every module projects its accounts, grants and
 * roles. The runtime registers `republishable()` among the `RepublishableHistories` of its kernel.
 */
final class AccessHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory(
            [Role::STREAM, Account::STREAM],
            new AccessPublicEventTranslator(),
            RepublishablePublicEvents::PUBLIC_EVENTS,
        );
    }
}
