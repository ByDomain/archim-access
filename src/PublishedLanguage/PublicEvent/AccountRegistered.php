<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

/**
 * An account `id` for `subject` at `issuer` (an OpenID Connect provider): a `person` or a machine `client`,
 * `awaiting_activation` or `active`, acting for `party` (a party id from Party) or for nobody while null. `id` is a
 * UUID derived from the issuer and the subject.
 */
final readonly class AccountRegistered implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.access.account_registered';

    public function __construct(
        public string $id,
        public int $version,
        public string $kind,
        public string $issuer,
        public string $subject,
        public string $status,
        public ?string $party,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
