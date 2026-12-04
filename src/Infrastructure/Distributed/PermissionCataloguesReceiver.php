<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\Distributed;

use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use ArchIM\Access\PublishedLanguage\Distributed\AccessCommands;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\PermissionCatalogueGateway;
use ArchIM\Access\PublishedLanguage\ResourceKind;
use ArchIM\Access\PublishedLanguage\RoleName;
use Assert\Assertion;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;

/**
 * A module's catalogue of permissions from its deployment (`AccessCommands::REPLACE_PERMISSION_CATALOGUE`), read and
 * handed to `PermissionCatalogueGateway`. Repeating it changes nothing, and an older one arriving late changes nothing
 * either, so no deduplication is needed. A catalogue Access cannot read throws: the message is retried and kept with
 * the deployment's failed messages, where the sending app's fault is seen.
 */
final class PermissionCataloguesReceiver
{
    /** @param array<string, mixed> $command */
    #[Distributed]
    #[CommandHandler(AccessCommands::REPLACE_PERMISSION_CATALOGUE, endpointId: 'access.distributed.replace_permission_catalogue')]
    public function replace(array $command, #[Reference] PermissionCatalogueGateway $catalogues): void
    {
        $catalogues->replace(self::catalogue($command));
    }

    /** @param array<string, mixed> $command */
    public static function catalogue(array $command): ReplacePermissionCatalogue
    {
        Assertion::string($command['module'] ?? null, 'module is required');
        Assertion::string($command['publishedAt'] ?? null, 'publishedAt is required');
        Assertion::isArray($command['permissions'] ?? null, 'permissions is a list');
        $publishedAt = \DateTimeImmutable::createFromFormat(\DATE_RFC3339_EXTENDED, $command['publishedAt']) ?: \DateTimeImmutable::createFromFormat(\DATE_ATOM, $command['publishedAt']) ?: \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.uP', $command['publishedAt']);
        Assertion::isInstanceOf($publishedAt, \DateTimeImmutable::class, \sprintf('publishedAt is not a moment: %s', $command['publishedAt']));

        return new ReplacePermissionCatalogue(
            ModuleName::of($command['module']),
            array_values(array_map(self::permission(...), $command['permissions'])),
            $publishedAt->setTimezone(new \DateTimeZone('UTC')),
        );
    }

    private static function permission(mixed $permission): CataloguedPermission
    {
        Assertion::isArray($permission, 'A permission is an object');
        Assertion::string($permission['permission'] ?? null, 'A permission has its name');
        Assertion::string($permission['description'] ?? null, 'A permission has a description');
        $defaultRoles = $permission['defaultRoles'] ?? [];
        $resourceKinds = $permission['resourceKinds'] ?? [];
        Assertion::allString($defaultRoles, 'defaultRoles is a list of role names');
        Assertion::allString($resourceKinds, 'resourceKinds is a list of kinds of resource');

        return new CataloguedPermission(
            Permission::of($permission['permission']),
            $permission['description'],
            array_map(RoleName::of(...), $defaultRoles),
            array_map(ResourceKind::of(...), $resourceKinds),
        );
    }
}
