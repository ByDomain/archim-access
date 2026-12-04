<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/**
 * An account registered on first sign-in awaits an administrator's activation, unless its issuer is configured to
 * activate at once; only an active account acts. A suspended account is denied everywhere until it is activated again.
 */
enum AccountStatus: string
{
    case AWAITING_ACTIVATION = 'awaiting_activation';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
}
