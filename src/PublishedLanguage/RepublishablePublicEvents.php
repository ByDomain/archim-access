<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

/**
 * The public events of Access a module deployed later may have re-published to it (ADR 0010), part of its published
 * language. Every public event of Access is a fact that builds state, so all of them may be re-published;
 * `ContractTest` keeps the list in step with the schemas.
 */
final class RepublishablePublicEvents
{
    public const array PUBLIC_EVENTS = [
        PublicEvent\AccountRegistered::PUBLIC_NAME,
        PublicEvent\AccountLinkedToParty::PUBLIC_NAME,
        PublicEvent\AccountActivated::PUBLIC_NAME,
        PublicEvent\AccountSuspended::PUBLIC_NAME,
        PublicEvent\RoleGranted::PUBLIC_NAME,
        PublicEvent\RoleRevoked::PUBLIC_NAME,
        PublicEvent\RoleDefined::PUBLIC_NAME,
        PublicEvent\RolePermissionsChanged::PUBLIC_NAME,
        PublicEvent\RoleRemoved::PUBLIC_NAME,
    ];
}
