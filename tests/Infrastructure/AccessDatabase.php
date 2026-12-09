<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure;

use ArchIM\Access\AccessReferences;
use ArchIM\Access\Account;
use ArchIM\Access\Fixtures\RecordingDistributedBus;
use ArchIM\Access\Infrastructure\Config\AccessConfig;
use ArchIM\Access\Infrastructure\Converter\AccessEventConverters;
use ArchIM\Access\Infrastructure\Converter\AccessIdConverters;
use ArchIM\Access\Infrastructure\Distributed\PermissionCataloguesReceiver;
use ArchIM\Access\Infrastructure\Party\KnownParties;
use ArchIM\Access\Infrastructure\ProviderDirectory\InMemoryProviderDirectory;
use ArchIM\Access\Infrastructure\ProviderDirectory\ProviderDirectoryCalls;
use ArchIM\Access\Infrastructure\PublicEvent\AccessHistory;
use ArchIM\Access\Infrastructure\PublicEvent\AccessPublicEventTranslator;
use ArchIM\Access\Infrastructure\ReadModel\AccountsProjection;
use ArchIM\Access\Infrastructure\ReadModel\CataloguesProjection;
use ArchIM\Access\Infrastructure\ReadModel\DbalAccessQueries;
use ArchIM\Access\Infrastructure\ReadModel\DbalAccessReferences;
use ArchIM\Access\Infrastructure\ReadModel\RolesProjection;
use ArchIM\Access\PermissionCatalogue;
use ArchIM\Access\PermissionCatalogues;
use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\PublishedLanguage\AccountGateway;
use ArchIM\Access\PublishedLanguage\PartyId;
use ArchIM\Access\PublishedLanguage\PermissionCatalogueGateway;
use ArchIM\Access\PublishedLanguage\RoleGateway;
use ArchIM\Access\ReadModel\AccessQueriesGateway;
use ArchIM\Access\Role;
use ArchIM\Access\TrustedIssuers;
use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\Republication\PublicEventRepublication;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ArchIM\Testing\ShortReceiveTimeout;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\DistributedBus;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Access as it runs in its deployment, for the integration tests: its streams in the PDO event store, the synchronous
 * read models of accounts, roles and catalogues (read by the commands through `DbalAccessReferences`), the receivers of
 * Party's public events and of other deployments' catalogues, the `access.party_events` and
 * `access.provider_directory` DBAL channels and the public event outbox, all on one connection. The provider directory
 * of `ISSUER` is in memory, and the Distributed Bus the outbox forwards to is recorded.
 *
 * The database outlives a test: modules, roles and subjects are named afresh by each test, and the shipped roles
 * gather the permissions of every module the tests published.
 */
final class AccessDatabase
{
    public const string ISSUER = 'https://id.example.com/realms/archim';

    private static ?DbalConnectionFactory $previous = null;

    public static function databaseDsn(): string
    {
        return getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test';
    }

    /** Skips the test locally (fails it in CI) when PostgreSQL is not reachable. */
    public static function requireDatabase(TestCase $test): void
    {
        try {
            self::connection()->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                TestCase::fail('PostgreSQL is not available in CI: ' . $exception->getMessage());
            }
            TestCase::markTestSkipped('PostgreSQL is not available: ' . $exception->getMessage());
        }
    }

    public static function bootstrap(
        RecordingDistributedBus $distributedBus = new RecordingDistributedBus(),
        InMemoryProviderDirectory $directory = new InMemoryProviderDirectory(),
    ): FlowTestSupport {
        // PHPUnit keeps every test, and the Ecotone it holds, until the run ends: the previous test's connection is
        // closed here, or the integration suite runs out of PostgreSQL's connections
        self::$previous?->createContext()->getDbalConnection()->close();
        $connectionFactory = self::$previous = new DbalConnectionFactory(self::databaseDsn());
        self::migrate();
        $services = [
            new AccessEventConverters(),
            new AccessIdConverters(),
            new AccessPublicEventTranslator(),
            new PermissionCatalogues(),
            new ProviderDirectoryCalls(),
            new PermissionCataloguesReceiver(),
            new AccountsProjection($connectionFactory),
            new RolesProjection($connectionFactory),
            new CataloguesProjection($connectionFactory),
            new DbalAccessQueries($connectionFactory),
            new KnownParties($connectionFactory),
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new RepublishedPublicEventReceiver(),
            new JsonArrayConverter(),
        ];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                ...self::eventClasses(),
                Account::class, Role::class, PermissionCatalogue::class,
                AccountGateway::class, RoleGateway::class, PermissionCatalogueGateway::class,
                AccessQueriesGateway::class, RepublicationGateway::class,
                ...array_map(get_class(...), $services),
            ],
            containerOrAvailableServices: [
                ...$services,
                AccessReferences::class => new DbalAccessReferences($connectionFactory),
                TrustedIssuers::class => TrustedIssuers::of([self::ISSUER => false]),
                ProviderDirectories::class => ProviderDirectories::configured([self::ISSUER => $directory]),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
                RepublishableHistories::class => new RepublishableHistories(AccessHistory::republishable()),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('access')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(ShortReceiveTimeout::of([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                    ...AccessConfig::extensionObjects(),
                ])),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /**
     * What the module's migration will do: the read models and the record of parties the commands read exist before
     * the first command or event.
     */
    public static function migrate(): void
    {
        foreach ([...AccountsProjection::schemaSql(), ...RolesProjection::schemaSql(), ...CataloguesProjection::schemaSql(), ...KnownParties::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
    }

    /** Handles every message waiting on one of the module's channels. */
    public static function drain(FlowTestSupport $ecotone, string $channel): void
    {
        $ecotone->run($channel, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
    }

    /** Messages waiting on one of the module's channels (0 before the table exists). */
    public static function waitingMessages(string $channel): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    /** As if Party's registration of `party` had arrived (the receiver itself is tested in `AccessIntegrationTest`). */
    public static function knowParty(PartyId $party): void
    {
        self::connection()->executeStatement(
            'INSERT INTO ' . KnownParties::TABLE . " (party_id, kind, version, registered_at) VALUES (?, 'person', 1, now()) ON CONFLICT DO NOTHING",
            [(string) $party],
        );
    }

    /**
     * Messages waiting in an outbox channel.
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    public static function waitingIn(string $channel): array
    {
        try {
            $rows = self::connection()->fetchAllAssociative('SELECT body, properties FROM enqueue WHERE queue = ? ORDER BY published_at, id', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return [];
        }

        return array_map(static function (array $row): array {
            $headers = json_decode($row['properties'], true, flags: \JSON_THROW_ON_ERROR);

            return [
                'name' => $headers['public.name'],
                'eventId' => $headers['public.eventId'],
                'occurredAt' => (int) $headers['public.occurredAt'],
                'payload' => json_decode($row['body'], true, flags: \JSON_THROW_ON_ERROR),
                'consumer' => $headers[PublicEventRepublication::CONSUMER] ?? null,
            ];
        }, $rows);
    }

    public static function clearChannel(string $channel): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /** @return list<string> the names an aggregate's events are stored under, in order */
    public static function storedEventNames(string $stream, string $aggregateId): array
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);

        return $table === false ? [] : self::connection()->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ? ORDER BY no', $table), [$aggregateId]);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }

    /**
     * The module's private events, so that Ecotone stores them under their `#[NamedEvent]` names, as a deployment that
     * scans the namespace does; an event class Ecotone has not resolved is stored under its class name.
     *
     * @return list<class-string>
     */
    private static function eventClasses(): array
    {
        return array_map(static fn(string $file): string => 'ArchIM\\Access\\Event\\' . basename($file, '.php'), glob(__DIR__ . '/../../src/Event/*.php') ?: []);
    }
}
