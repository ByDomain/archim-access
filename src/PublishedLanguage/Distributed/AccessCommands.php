<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Distributed;

/**
 * The commands Access accepts from other deployments over the Distributed Bus (ADR 0017, as Party's in ADR 0012),
 * JSON with the schema `<routing key>.json` in Access's contract package
 * (`packages/access-contract/schema/distributed/`, ADR 0013): `DistributedBus::sendCommand(AccessCommands::SERVICE,
 * AccessCommands::REPLACE_PERMISSION_CATALOGUE, $json, 'application/json')`.
 *
 * - `access.replace_permission_catalogue`: a module's catalogue of permissions, which its app sends through its
 *   outbox at every deploy: `module`, `publishedAt` (the moment of the deploy, which orders catalogues) and
 *   `permissions`, each with its `description`, `defaultRoles` (shipped roles only) and `resourceKinds`. No reply: a
 *   catalogue Access cannot read is a fault of the sending app, so it fails, is retried and ends where the
 *   deployment's failed messages are kept.
 */
final class AccessCommands
{
    /** Ecotone service name of the Access deployment. */
    public const string SERVICE = 'access';

    public const string REPLACE_PERMISSION_CATALOGUE = 'access.replace_permission_catalogue';
}
