<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure;

use ArchIM\Access\AccessReferences;
use ArchIM\Access\Infrastructure\Config\AccessConfig;
use ArchIM\Access\Infrastructure\Party\KnownParties;
use ArchIM\Access\Infrastructure\PublicEvent\AccessHistory;
use ArchIM\Access\Infrastructure\ReadModel\AccountsProjection;
use ArchIM\Access\Infrastructure\ReadModel\CataloguesProjection;
use ArchIM\Access\Infrastructure\ReadModel\DbalAccessReferences;
use ArchIM\Access\Infrastructure\ReadModel\RolesProjection;
use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\TrustedIssuers;
use ArchIM\Messaging\Assembly\ModuleAssembly;
use ArchIM\Messaging\Republication\RepublishableHistory;
use Interop\Queue\ConnectionFactory;

/**
 * Access as a deployment runs it: its ports with their defaults, its channels, the tables its migration creates and the
 * history it re-publishes. The issuers Access trusts and their provider directories are the deployment's: by default
 * it trusts none, so no subject signs in until the deployment names its issuers.
 */
final class AccessAssembly implements ModuleAssembly
{
    public const string NAME = 'access';

    public function name(): string
    {
        return self::NAME;
    }

    public function namespaces(): array
    {
        return ['ArchIM\Access'];
    }

    public function ports(): array
    {
        return [
            AccessReferences::class => AccessReferences::class,
            TrustedIssuers::class => TrustedIssuers::class,
            ProviderDirectories::class => ProviderDirectories::class,
        ];
    }

    public function port(string $id, ConnectionFactory $connectionFactory): object
    {
        return match ($id) {
            AccessReferences::class => new DbalAccessReferences($connectionFactory),
            TrustedIssuers::class => TrustedIssuers::none(),
            ProviderDirectories::class => ProviderDirectories::none(),
            default => throw new \InvalidArgumentException(\sprintf('Access has no port %s', $id)),
        };
    }

    public function extensionObjects(): array
    {
        return AccessConfig::extensionObjects();
    }

    /**
     * The read models and the record of parties: commands read the accounts, roles and known parties before their
     * projections may have run, and the HTTP API reads them before there are any.
     */
    public function schemaSql(): array
    {
        return [...AccountsProjection::schemaSql(), ...RolesProjection::schemaSql(), ...CataloguesProjection::schemaSql(), ...KnownParties::schemaSql()];
    }

    public function republishableHistory(): RepublishableHistory
    {
        return AccessHistory::republishable();
    }
}
