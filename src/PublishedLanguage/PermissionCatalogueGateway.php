<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The modules' permission catalogues. Another module's app sends its catalogue over the Distributed Bus
 * (`Distributed\AccessCommands::REPLACE_PERMISSION_CATALOGUE`); Access's own app replaces Access's catalogue
 * (`AccessPermissions::catalogue()`) through this gateway at deploy. `#[DbalTransaction]`, as every gateway.
 */
#[DbalTransaction]
interface PermissionCatalogueGateway
{
    final public const string REPLACE = 'access.permission_catalogue.replace';

    #[BusinessMethod(self::REPLACE)]
    public function replace(#[Payload] ReplacePermissionCatalogue $command): void;
}
