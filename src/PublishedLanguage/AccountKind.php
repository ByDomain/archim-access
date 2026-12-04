<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/**
 * A person signs in at the provider; a machine client (a customer's system, a connector) uses the client credentials
 * grant and is registered by an administrator only.
 */
enum AccountKind: string
{
    case PERSON = 'person';
    case CLIENT = 'client';
}
