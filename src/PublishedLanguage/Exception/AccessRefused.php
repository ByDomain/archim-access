<?php

declare(strict_types=1);

namespace ArchIM\Access\PublishedLanguage\Exception;

/** A command Access does not carry out, with the reason: an untrusted issuer, an unknown party or role, … */
final class AccessRefused extends \DomainException {}
