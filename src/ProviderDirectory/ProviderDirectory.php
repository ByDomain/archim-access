<?php

declare(strict_types=1);

namespace ArchIM\Access\ProviderDirectory;

use ArchIM\Access\PublishedLanguage\Subject;

/**
 * What Access asks of one OpenID Connect provider's administration API (ADR 0017), the port its adapters implement
 * (Keycloak first, `archim/access-keycloak`). It manages people, not machine clients. Every operation is idempotent
 * at the provider: a repeated call after a failure must not fail or duplicate.
 */
interface ProviderDirectory
{
    /**
     * Creates the user with the address, or finds the one the provider already has, and sends them an invitation to set
     * their credentials.
     *
     * @return Subject the user's subject at the provider, the `sub` of their tokens
     */
    public function invite(#[\SensitiveParameter] string $email): Subject;

    /** The user can no longer sign in. */
    public function disable(Subject $subject): void;

    /** The user can sign in again. */
    public function enable(Subject $subject): void;

    /** The provider sends the user a reset of their credentials. */
    public function sendCredentialsReset(Subject $subject): void;
}
