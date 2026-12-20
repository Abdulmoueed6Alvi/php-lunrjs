<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Removes non-word characters (anything but A-Z, a-z, 0-9 and _) from the
 * start and end of each token, like lunr.trimmer.
 */
final class Trimmer
{
    public static function trim(Token $token): Token
    {
        return $token->update(static fn (string $s): string => (string) preg_replace('/\A[^A-Za-z0-9_]+|[^A-Za-z0-9_]+\z/u', '', $s));
    }
}
