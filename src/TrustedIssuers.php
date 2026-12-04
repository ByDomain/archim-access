<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\PublishedLanguage\Issuer;

/**
 * The OpenID Connect providers a deployment trusts, from the configuration of its app: only their accounts are
 * registered. An account registered on first sign-in awaits an administrator's activation, unless its issuer is
 * configured to activate its accounts at once (ADR 0017).
 */
final readonly class TrustedIssuers
{
    /** @param array<string, bool> $activeAtOnce by issuer */
    private function __construct(private array $activeAtOnce) {}

    /** @param array<string, bool> $issuers the issuer's URL => whether its accounts are active at once */
    public static function of(array $issuers): self
    {
        foreach (array_keys($issuers) as $issuer) {
            Issuer::of((string) $issuer);
        }

        return new self($issuers);
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function trusts(Issuer $issuer): bool
    {
        return \array_key_exists($issuer->value, $this->activeAtOnce);
    }

    public function activatesAtOnce(Issuer $issuer): bool
    {
        return $this->activeAtOnce[$issuer->value] ?? false;
    }
}
