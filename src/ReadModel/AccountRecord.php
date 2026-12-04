<?php

declare(strict_types=1);

namespace ArchIM\Access\ReadModel;

/**
 * An account as Access holds it: `kind` is `person` or `client`, `status` `awaiting_activation`, `active` or
 * `suspended`, `partyId` null while it acts for nobody; its grants by role, then resource.
 */
final readonly class AccountRecord
{
    /** @param list<GrantRecord> $grants */
    public function __construct(
        public string $accountId,
        public string $kind,
        public string $issuer,
        public string $subject,
        public string $status,
        public ?string $partyId,
        public \DateTimeImmutable $registeredAt,
        public array $grants,
    ) {}
}
