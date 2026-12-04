<?php

declare(strict_types=1);

namespace ArchIM\Access\Infrastructure\Distributed;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A catalogue Access cannot read is refused with the reason, before anything is written: the message then fails and
 * is kept with the deployment's failed messages, where the sending app's fault is seen.
 */
final class PermissionCataloguesReceiverTest extends TestCase
{
    private const array CATALOGUE = [
        'module' => 'party',
        'publishedAt' => '2026-12-04T09:00:00+00:00',
        'permissions' => [['permission' => 'party.view', 'description' => 'See parties']],
    ];

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function unreadable_provider(): iterable
    {
        $permission = self::CATALOGUE['permissions'][0];
        yield 'no module' => [['module' => null], 'module is required'];
        yield 'no moment' => [['publishedAt' => null], 'publishedAt is required'];
        yield 'a moment that is not one' => [['publishedAt' => 'yesterday'], 'publishedAt is not a moment: yesterday'];
        yield 'no permissions' => [['permissions' => null], 'permissions is a list'];
        yield 'a permission that is not an object' => [['permissions' => ['party.view']], 'A permission is an object'];
        yield 'a permission without its name' => [['permissions' => [['description' => 'See parties']]], 'A permission has its name'];
        yield 'a permission without a description' => [['permissions' => [['permission' => 'party.view']]], 'A permission has a description'];
        yield 'default roles that are not names' => [['permissions' => [['defaultRoles' => [1]] + $permission]], 'defaultRoles is a list of role names'];
        yield 'kinds of resource that are not names' => [['permissions' => [['resourceKinds' => [true]] + $permission]], 'resourceKinds is a list of kinds of resource'];
    }

    /** @param array<string, mixed> $change */
    #[Test]
    #[DataProvider('unreadable_provider')]
    public function a_catalogue_access_cannot_read_is_refused_with_the_reason(array $change, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        PermissionCataloguesReceiver::catalogue(array_filter($change + self::CATALOGUE, static fn(mixed $value): bool => $value !== null));
    }

    #[Test]
    public function the_lists_of_a_catalogue_are_read_as_lists(): void
    {
        $catalogue = PermissionCataloguesReceiver::catalogue(['permissions' => [3 => ['defaultRoles' => [2 => 'viewer'], 'resourceKinds' => [5 => 'party']] + self::CATALOGUE['permissions'][0]]] + self::CATALOGUE);

        self::assertSame([0], array_keys($catalogue->permissions));
        self::assertSame([0], array_keys($catalogue->permissions[0]->defaultRoles));
        self::assertSame([0], array_keys($catalogue->permissions[0]->resourceKinds));
    }
}
