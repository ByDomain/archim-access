<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\ProviderDirectory;

use ArchIM\Access\ProviderDirectory\ProviderDirectory;
use ArchIM\Access\PublishedLanguage\Subject;

/**
 * A provider directory kept in memory, for tests and for trying a deployment out: users by address, with a subject
 * derived from it, whether each is enabled, and the credentials resets sent. Idempotent as the port requires.
 */
final class InMemoryProviderDirectory implements ProviderDirectory
{
    /** @var array<string, string> subject by address */
    private array $subjects = [];

    /** @var array<string, bool> enabled by subject */
    private array $enabled = [];

    /** @var list<string> subjects, in the order of the resets sent */
    public private(set) array $resetsSent = [];

    /** @var list<string> addresses, in the order of the invitations sent */
    public private(set) array $invitationsSent = [];

    public function invite(#[\SensitiveParameter] string $email): Subject
    {
        $subject = $this->subjects[$email] ??= 'user-' . substr(hash('sha256', $email), 0, 16);
        $this->enabled[$subject] ??= true;
        $this->invitationsSent[] = $email;

        return Subject::of($subject);
    }

    public function disable(Subject $subject): void
    {
        $this->enabled[$subject->value] = false;
    }

    public function enable(Subject $subject): void
    {
        $this->enabled[$subject->value] = true;
    }

    public function sendCredentialsReset(Subject $subject): void
    {
        $this->resetsSent[] = $subject->value;
    }

    /** Null for a subject the directory never had: neither invited nor disabled or enabled. */
    public function isEnabled(Subject $subject): ?bool
    {
        return $this->enabled[$subject->value] ?? null;
    }
}
