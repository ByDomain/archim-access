<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure;

use ArchIM\Access\AccessReferences;
use ArchIM\Access\Infrastructure\ReadModel\DbalAccessReferences;
use ArchIM\Access\ProviderDirectory\ProviderDirectories;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\TrustedIssuers;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AccessAssemblyTest extends TestCase
{
    #[Test]
    public function the_ports_are_those_listed_each_its_own_id(): void
    {
        self::assertSame(
            [AccessReferences::class => AccessReferences::class, TrustedIssuers::class => TrustedIssuers::class, ProviderDirectories::class => ProviderDirectories::class],
            new AccessAssembly()->ports(),
        );
    }

    #[Test]
    public function the_references_are_read_from_the_database(): void
    {
        self::assertInstanceOf(DbalAccessReferences::class, new AccessAssembly()->port(AccessReferences::class, self::connectionFactory()));
    }

    #[Test]
    public function by_default_no_issuer_is_trusted_and_none_has_a_directory(): void
    {
        $assembly = new AccessAssembly();
        $issuer = Issuer::of('https://id.example.com/realms/archim');

        $trusted = $assembly->port(TrustedIssuers::class, self::connectionFactory());
        $directories = $assembly->port(ProviderDirectories::class, self::connectionFactory());

        self::assertInstanceOf(TrustedIssuers::class, $trusted);
        self::assertFalse($trusted->trusts($issuer));
        self::assertInstanceOf(ProviderDirectories::class, $directories);
        self::assertNull($directories->directoryOf($issuer));
    }

    #[Test]
    public function a_service_id_that_is_not_a_port_has_no_default(): void
    {
        $this->expectExceptionMessage('Access has no port stdClass');

        new AccessAssembly()->port(\stdClass::class, self::connectionFactory());
    }

    #[Test]
    public function the_module_is_reached_at_its_name_and_resolved_from_its_namespace(): void
    {
        $assembly = new AccessAssembly();

        self::assertSame('access', $assembly->name());
        self::assertSame(['ArchIM\Access'], $assembly->namespaces());
    }

    private static function connectionFactory(): DbalConnectionFactory
    {
        return new DbalConnectionFactory('pgsql://archim:archim@localhost:1/none');
    }
}
