<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Fixtures\InMemoryAccessReferences;
use ArchIM\Access\Infrastructure\Config\AccessConfig;
use ArchIM\Access\Infrastructure\Converter\AccessIdConverters;
use ArchIM\Access\Infrastructure\ProviderDirectory\InMemoryProviderDirectory;
use ArchIM\Access\Infrastructure\ProviderDirectory\ProviderDirectoryCalls;
use ArchIM\Access\Infrastructure\PublicEvent\AccessPublicEventTranslator;
use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\PublishedLanguage\AccountGateway;
use ArchIM\Access\PublishedLanguage\Exception\AccessRefused;
use ArchIM\Access\PublishedLanguage\PermissionCatalogueGateway;
use ArchIM\Access\PublishedLanguage\RoleGateway;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Assert;

/**
 * Access in memory: accounts, roles and catalogues in the in-memory event-sourced repository, the references the
 * commands check kept from the events (`InMemoryAccessReferences`), the provider directory of `ISSUER` in memory,
 * public events recorded. Classes are listed, not scanned, so the database read models and the receivers of other
 * modules' messages stay out (they are tested on PostgreSQL).
 */
final class AccessTestSupport
{
    public const string ISSUER = 'https://id.example.com/realms/archim';
    public const string ISSUER_ACTIVE_AT_ONCE = 'https://partners.example.com';

    public static function bootstrap(
        InMemoryAccessReferences $references = new InMemoryAccessReferences(),
        InMemoryProviderDirectory $directory = new InMemoryProviderDirectory(),
        ?TrustedIssuers $issuers = null,
    ): FlowTestSupport {
        $services = [new AccessPublicEventTranslator(), new AccessIdConverters(), new PermissionCatalogues(), new ProviderDirectoryCalls(), $references];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [Account::class, Role::class, PermissionCatalogue::class, AccountGateway::class, RoleGateway::class, PermissionCatalogueGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                AccessReferences::class => $references,
                TrustedIssuers::class => $issuers ?? TrustedIssuers::of([self::ISSUER => false, self::ISSUER_ACTIVE_AT_ONCE => true]),
                ProviderDirectories::class => ProviderDirectories::configured([self::ISSUER => $directory]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(AccessConfig::inMemory()),
            addInMemoryEventSourcedRepository: true,
        );
    }

    public static function accounts(FlowTestSupport $ecotone): AccountGateway
    {
        return $ecotone->getGateway(AccountGateway::class);
    }

    public static function roles(FlowTestSupport $ecotone): RoleGateway
    {
        return $ecotone->getGateway(RoleGateway::class);
    }

    public static function catalogues(FlowTestSupport $ecotone): PermissionCatalogueGateway
    {
        return $ecotone->getGateway(PermissionCatalogueGateway::class);
    }

    /** The change is refused by Access with the reason, in the middle of a scenario. */
    public static function assertRefused(callable $change, string $reason): void
    {
        try {
            $change();
        } catch (AccessRefused $refused) {
            Assert::assertSame($reason, $refused->getMessage());

            return;
        }
        Assert::fail('Carried out, expected a refusal: ' . $reason);
    }

    /** Runs every call to the provider directory waiting on its channel, failing at the first error. */
    public static function callProviderDirectory(FlowTestSupport $ecotone): void
    {
        $ecotone->run(AccessConfig::PROVIDER_DIRECTORY, ExecutionPollingMetadata::createWithFinishWhenNoMessages());
    }
}
