<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\Converter;

use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\ModuleName;
use ArchIM\Access\PublishedLanguage\RoleName;
use Ecotone\Messaging\Attribute\Converter;

/** The identifiers of Access's aggregates in the event store metadata (`_aggregate_id`). */
final class AccessIdConverters
{
    #[Converter]
    public function toAccountId(string|\Stringable $value): AccountId
    {
        return AccountId::ofString((string) $value);
    }

    #[Converter]
    public function fromAccountId(AccountId $id): string
    {
        return (string) $id;
    }

    #[Converter]
    public function toRoleName(string|\Stringable $value): RoleName
    {
        return RoleName::of((string) $value);
    }

    #[Converter]
    public function fromRoleName(RoleName $role): string
    {
        return $role->name;
    }

    #[Converter]
    public function toModuleName(string|\Stringable $value): ModuleName
    {
        return ModuleName::of((string) $value);
    }

    #[Converter]
    public function fromModuleName(ModuleName $module): string
    {
        return $module->name;
    }
}
