<?php

declare(strict_types=1);

namespace ArchIM\Access\Fixtures;

/**
 * A module in another deployment following Access, as every module's user provider will (ADR 0017): it projects
 * accounts, grants and roles from the public events alone and resolves what an account may do. It reads only the
 * fields it needs, so the contract it depends on is what the schemas require.
 */
final class ModuleStandIn
{
    /** @var array<string, array{status: string, party: ?string, issuer: string, subject: string}> by account id */
    public array $accounts = [];

    /** @var array<string, list<array{role: string, resource: ?array{kind: string, id: string}}>> by account id */
    public array $grants = [];

    /** @var array<string, list<string>> permissions by role */
    public array $roles = [];

    /** @param array<string, mixed> $payload as received, decoded JSON */
    public function receive(string $publicName, array $payload): void
    {
        $id = $payload['id'];
        match ($publicName) {
            'public.access.account_registered' => $this->accounts[$id] = ['status' => $payload['status'], 'party' => $payload['party'], 'issuer' => $payload['issuer'], 'subject' => $payload['subject']],
            'public.access.account_linked_to_party' => $this->accounts[$id]['party'] = $payload['party'],
            'public.access.account_activated' => $this->accounts[$id]['status'] = 'active',
            'public.access.account_suspended' => $this->accounts[$id]['status'] = 'suspended',
            'public.access.role_granted' => $this->grants[$id][] = ['role' => $payload['role'], 'resource' => $payload['resource']],
            'public.access.role_revoked' => $this->grants[$id] = array_values(array_filter($this->grants[$id] ?? [], static fn(array $grant): bool => $grant !== ['role' => $payload['role'], 'resource' => $payload['resource']])),
            'public.access.role_defined', 'public.access.role_permissions_changed' => $this->roles[$id] = $payload['permissions'],
            'public.access.role_removed' => $this->roles[$id] = [],
            default => throw new \LogicException('Not followed: ' . $publicName),
        };
    }

    /** An active account holds the permission through a grant everywhere or on the resource (`kind:id`). */
    public function isGranted(string $issuer, string $subject, string $permission, ?string $resource = null): bool
    {
        foreach ($this->accounts as $id => $account) {
            if ($account['issuer'] !== $issuer || $account['subject'] !== $subject || $account['status'] !== 'active') {
                continue;
            }
            foreach ($this->grants[$id] ?? [] as $grant) {
                $scope = $grant['resource'] === null ? null : $grant['resource']['kind'] . ':' . $grant['resource']['id'];
                if (\in_array($permission, $this->roles[$grant['role']] ?? [], true) && ($scope === null || $scope === $resource)) {
                    return true;
                }
            }
        }

        return false;
    }
}
