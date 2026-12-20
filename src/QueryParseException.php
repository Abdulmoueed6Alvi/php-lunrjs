<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Raised when Index::search() cannot parse its query. start and end are
 * positions in UTF-16 code units, as in lunr.QueryParseError.
 */
final class QueryParseException extends LunrException
{
    public function __construct(string $message, public readonly int $start, public readonly int $end)
    {
        parent::__construct($message);
    }
}
