<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use ArchIM\Access\PublishedLanguage\Command\ReplacePermissionCatalogue;

/**
 * Access's own permissions, which protect its API (ADR 0017), and its catalogue, which its app replaces at every
 * deploy as any module's app sends its own.
 */
final class AccessPermissions
{
    public const string MODULE = 'access';

    /** Register, invite, link, activate and suspend accounts; define and change roles. */
    public const string MANAGE_ACCOUNTS = 'access.manage_accounts';

    /** Grant and revoke roles. */
    public const string GRANT = 'access.grant';

    public static function catalogue(\DateTimeImmutable $publishedAt): ReplacePermissionCatalogue
    {
        $administrator = [RoleName::of(RoleName::ADMINISTRATOR)];

        return new ReplacePermissionCatalogue(ModuleName::of(self::MODULE), [
            new CataloguedPermission(Permission::of(self::MANAGE_ACCOUNTS), 'Register, invite, activate and suspend accounts, link them to parties and define roles', $administrator),
            new CataloguedPermission(Permission::of(self::GRANT), 'Grant roles to accounts and revoke them', $administrator),
        ], $publishedAt);
    }
}
