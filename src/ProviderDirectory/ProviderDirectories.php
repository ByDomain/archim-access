<?php

declare(strict_types=1);

namespace ArchIM\Access\ProviderDirectory;

use ArchIM\Access\PublishedLanguage\Issuer;

/**
 * The provider directories of a deployment, by issuer, from the configuration of its app. An issuer without one works
 * with just-in-time registration, and its users are managed in the provider's own console (ADR 0017): suspending an
 * account then only denies it in ArchIM.
 */
final readonly class ProviderDirectories
{
    /** @param array<string, ProviderDirectory> $directories by issuer */
    private function __construct(private array $directories) {}

    /** @param array<string, ProviderDirectory> $directories the issuer's URL => its directory */
    public static function configured(array $directories): self
    {
        foreach (array_keys($directories) as $issuer) {
            Issuer::of((string) $issuer);
        }

        return new self($directories);
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function directoryOf(Issuer $issuer): ?ProviderDirectory
    {
        return $this->directories[$issuer->value] ?? null;
    }
}
