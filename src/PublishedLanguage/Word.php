<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage;

use Assert\Assertion;

/**
 * The words of Access's vocabularies (role names, resource kinds, modules): lowercase words joined by hyphens, at most
 * 64 characters.
 *
 * @internal
 */
final class Word
{
    public const string PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/D';

    public static function assert(string $word, string $what): void
    {
        Assertion::regex($word, self::PATTERN, \sprintf('"%s" is not %s: lowercase words joined by hyphens', $word, $what));
        Assertion::maxLength($word, 64, \sprintf('%s has at most 64 characters', ucfirst($what)));
    }
}
