<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Marks an array to be written as a JSON object, with $depth more levels of
 * objects below it (so that an empty array becomes {} rather than []).
 *
 * @internal
 */
final class JsonObject
{
    /** @param array<array-key, mixed> $data */
    public function __construct(public readonly array $data, public readonly int $depth = 0)
    {
    }
}
