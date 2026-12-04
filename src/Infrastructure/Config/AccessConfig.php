<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\Config;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;

/**
 * Channels of Access, internal to it, so DBAL channels in its database. The runtime package loads `extensionObjects()`
 * and runs their consumers (`ecotone:run <channel>`); model tests use `inMemory()` instead.
 *
 * - `access.party_events` carries Party's public events Access follows (`KnownParties`), received over the Distributed
 *   Bus, so that a failure is retried without blocking other consumers.
 * - `access.provider_directory` carries the calls to the provider directories that follow a committed change
 *   (`ProviderDirectoryCalls`), so that a provider that is down delays them and they are retried.
 */
final class AccessConfig
{
    public const string PARTY_EVENTS = 'access.party_events';
    public const string PROVIDER_DIRECTORY = 'access.provider_directory';

    /** @return list<object> */
    public static function extensionObjects(): array
    {
        return [DbalBackedMessageChannelBuilder::create(self::PARTY_EVENTS), DbalBackedMessageChannelBuilder::create(self::PROVIDER_DIRECTORY)];
    }

    /** @return list<object> */
    public static function inMemory(): array
    {
        return [SimpleMessageChannelBuilder::createQueueChannel(self::PARTY_EVENTS), SimpleMessageChannelBuilder::createQueueChannel(self::PROVIDER_DIRECTORY)];
    }
}
