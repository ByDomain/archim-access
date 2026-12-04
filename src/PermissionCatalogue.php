<?php

declare(strict_types=1);

namespace ArchIM\Access;

use ArchIM\Access\Event\PermissionCatalogueReplaced;
use ArchIM\Access\PublishedLanguage\CataloguedPermission;
use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\Permission;
use ArchIM\Access\PublishedLanguage\PermissionCatalogueGateway;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

/**
 * A module's catalogue of permissions, as its app last published it (ADR 0017). Each deploy publishes it again: a
 * catalogue published after the one held replaces it and is recorded even when nothing changed, so that one published
 * in between and delivered late is recognised as older and changes nothing. What the replacement adds and drops is
 * carried to the roles by `PermissionCatalogues`.
 */
#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class PermissionCatalogue
{
    use WithAggregateVersioning;

    public const string STREAM = 'access_permission_catalogue';
    public const string AGGREGATE_TYPE = 'access_permission_catalogue';

    #[Identifier]
    private ModuleName $module;

    /** @var list<CataloguedPermission> */
    private array $permissions;

    private \DateTimeImmutable $publishedAt;

    /** @return list<object> */
    #[CommandHandler(PermissionCatalogueGateway::REPLACE)]
    public static function publish(#[Payload] ReplacePermissionCatalogue $command): array
    {
        $permissions = self::sorted($command->permissions);

        return [new PermissionCatalogueReplaced($command->module, $permissions, self::namesOf($permissions), [], Utc::of($command->publishedAt))];
    }

    /** @return list<object> */
    #[CommandHandler(PermissionCatalogueGateway::REPLACE)]
    public function replace(#[Payload] ReplacePermissionCatalogue $command): array
    {
        $publishedAt = Utc::of($command->publishedAt);
        if ($publishedAt <= $this->publishedAt) {
            return [];
        }
        $permissions = self::sorted($command->permissions);
        $held = self::namesOf($this->permissions);
        $published = self::namesOf($permissions);

        return [new PermissionCatalogueReplaced($this->module, $permissions, Permissions::without($published, $held), Permissions::without($held, $published), $publishedAt)];
    }

    /** @return list<CataloguedPermission> by name */
    public function permissions(): array
    {
        return $this->permissions;
    }

    #[EventSourcingHandler]
    public function applyPermissionCatalogueReplaced(PermissionCatalogueReplaced $event): void
    {
        $this->module = $event->module;
        $this->permissions = $event->permissions;
        $this->publishedAt = $event->publishedAt;
    }

    /**
     * @param list<CataloguedPermission> $permissions
     *
     * @return list<CataloguedPermission>
     */
    private static function sorted(array $permissions): array
    {
        usort($permissions, static fn(CataloguedPermission $left, CataloguedPermission $right): int => $left->permission->name <=> $right->permission->name);

        return $permissions;
    }

    /**
     * @param list<CataloguedPermission> $permissions
     *
     * @return list<Permission>
     */
    private static function namesOf(array $permissions): array
    {
        return array_map(static fn(CataloguedPermission $permission): Permission => $permission->permission, $permissions);
    }
}
