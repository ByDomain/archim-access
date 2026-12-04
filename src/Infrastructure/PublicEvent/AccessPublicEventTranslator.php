<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\PublicEvent;

use ArchIM\Access\Event;
use ArchIM\Access\Infrastructure\Converter\StoredValues;
use ArchIM\Access\PublishedLanguage\PublicEvent;
use ArchIM\Messaging\SourceEvent;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/**
 * Translates Access's private events into its public events, inside the command transaction. A requested credentials
 * reset and a replaced catalogue stay private: the first concerns the provider only, the second reaches the modules as
 * the changes of the roles it leads to.
 */
final class AccessPublicEventTranslator
{
    #[EventHandler(listenTo: Event\AccountRegistered::NAME, endpointId: 'access.public_event.account_registered')]
    public function accountRegistered(Event\AccountRegistered $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(
            new PublicEvent\AccountRegistered($source->aggregateId, $source->version, $event->kind->value, $event->issuer->value, $event->subject->value, $event->status->value, $event->party === null ? null : (string) $event->party),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\AccountLinkedToParty::NAME, endpointId: 'access.public_event.account_linked_to_party')]
    public function accountLinkedToParty(Event\AccountLinkedToParty $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\AccountLinkedToParty($source->aggregateId, $source->version, (string) $event->party), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\AccountActivated::NAME, endpointId: 'access.public_event.account_activated')]
    public function accountActivated(Event\AccountActivated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\AccountActivated($source->aggregateId, $source->version), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\AccountSuspended::NAME, endpointId: 'access.public_event.account_suspended')]
    public function accountSuspended(Event\AccountSuspended $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\AccountSuspended($source->aggregateId, $source->version), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\RoleGranted::NAME, endpointId: 'access.public_event.role_granted')]
    public function roleGranted(Event\RoleGranted $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $grant = StoredValues::grant($event->grant);
        $eventBus->publish(new PublicEvent\RoleGranted($source->aggregateId, $source->version, $grant['role'], $grant['resource']), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\RoleRevoked::NAME, endpointId: 'access.public_event.role_revoked')]
    public function roleRevoked(Event\RoleRevoked $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $grant = StoredValues::grant($event->grant);
        $eventBus->publish(new PublicEvent\RoleRevoked($source->aggregateId, $source->version, $grant['role'], $grant['resource']), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\RoleDefined::NAME, endpointId: 'access.public_event.role_defined')]
    public function roleDefined(Event\RoleDefined $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\RoleDefined($source->aggregateId, $source->version, StoredValues::permissions($event->permissions)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\RolePermissionsChanged::NAME, endpointId: 'access.public_event.role_permissions_changed')]
    public function rolePermissionsChanged(Event\RolePermissionsChanged $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\RolePermissionsChanged($source->aggregateId, $source->version, StoredValues::permissions($event->permissions)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\RoleRemoved::NAME, endpointId: 'access.public_event.role_removed')]
    public function roleRemoved(Event\RoleRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\RoleRemoved($source->aggregateId, $source->version), metadata: $source->publicMetadata());
    }
}
