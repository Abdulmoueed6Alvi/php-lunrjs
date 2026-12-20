<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Turns a query string into clauses, like lunr.QueryParser. The syntax:
 * "foo bar" (either), "+foo" (required), "-foo" (prohibited), "title:foo"
 * (one field), "foo*" (wildcard), "foo~1" (fuzzy), "foo^10" (boost) and
 * "\:" to escape a special character.
 *
 * @internal
 */
final class QueryParser
{
    private QueryLexer $lexer;

    /** @var list<array{type: string, str: string, start: int, end: int}> */
    private array $lexemes = [];

    /** @var array<string, mixed> */
    private array $currentClause = [];

    private int $lexemeIdx = 0;

    public function __construct(string $str, private Query $query)
    {
        $this->lexer = new QueryLexer($str);
    }

    public function parse(): Query
    {
        $this->lexer->run();
        $this->lexemes = $this->lexer->lexemes;
        $state = 'parseClause';
        while ($state !== null) {
            $state = $this->{$state}();
        }

        return $this->query;
    }

    /** @return array{type: string, str: string, start: int, end: int}|null */
    private function peek(): ?array
    {
        return $this->lexemes[$this->lexemeIdx] ?? null;
    }

    /** @return array{type: string, str: string, start: int, end: int}|null */
    private function consume(): ?array
    {
        $lexeme = $this->peek();
        $this->lexemeIdx++;

        return $lexeme;
    }

    private function nextClause(): void
    {
        $this->query->clause($this->currentClause);
        $this->currentClause = [];
    }

    /** @param array{type: string, str: string, start: int, end: int} $lexeme */
    private static function error(string $message, array $lexeme): never
    {
        throw new QueryParseException($message, $lexeme['start'], $lexeme['end']);
    }

    private function parseClause(): ?string
    {
        $lexeme = $this->peek();
        if ($lexeme === null) {
            return null;
        }

        return match ($lexeme['type']) {
            QueryLexer::PRESENCE => 'parsePresence',
            QueryLexer::FIELD => 'parseField',
            QueryLexer::TERM => 'parseTerm',
            default => self::error(
                "expected either a field or a term, found {$lexeme['type']}"
                    . ($lexeme['str'] !== '' ? " with value '{$lexeme['str']}'" : ''),
                $lexeme
            ),
        };
    }

    private function parsePresence(): ?string
    {
        $lexeme = $this->consume();
        if ($lexeme === null) {
            return null;
        }
        switch ($lexeme['str']) {
            case '-':
                $this->currentClause['presence'] = Query::PROHIBITED;
                break;
            case '+':
                $this->currentClause['presence'] = Query::REQUIRED;
                break;
            default:
                self::error("unrecognised presence operator'{$lexeme['str']}'", $lexeme);
        }
        $next = $this->peek();
        if ($next === null) {
            self::error('expecting term or field, found nothing', $lexeme);
        }

        return match ($next['type']) {
            QueryLexer::FIELD => 'parseField',
            QueryLexer::TERM => 'parseTerm',
            default => self::error("expecting term or field, found '{$next['type']}'", $next),
        };
    }

    private function parseField(): ?string
    {
        $lexeme = $this->consume();
        if ($lexeme === null) {
            return null;
        }
        if (!in_array($lexeme['str'], $this->query->allFields, true)) {
            $possible = implode(', ', array_map(static fn ($f) => "'{$f}'", $this->query->allFields));
            self::error("unrecognised field '{$lexeme['str']}', possible fields: {$possible}", $lexeme);
        }
        $this->currentClause['fields'] = [$lexeme['str']];
        $next = $this->peek();
        if ($next === null) {
            self::error('expecting term, found nothing', $lexeme);
        }
        if ($next['type'] === QueryLexer::TERM) {
            return 'parseTerm';
        }
        self::error("expecting term, found '{$next['type']}'", $next);
    }

    private function parseTerm(): ?string
    {
        $lexeme = $this->consume();
        if ($lexeme === null) {
            return null;
        }
        $this->currentClause['term'] = Util::lowercase($lexeme['str']);
        if (str_contains($lexeme['str'], '*')) {
            $this->currentClause['usePipeline'] = false;
        }

        return $this->afterClausePart();
    }

    private function parseEditDistance(): ?string
    {
        $lexeme = $this->consume();
        if ($lexeme === null) {
            return null;
        }
        $value = self::parseInt($lexeme['str']);
        if ($value === null) {
            self::error('edit distance must be numeric', $lexeme);
        }
        $this->currentClause['editDistance'] = $value;

        return $this->afterClausePart();
    }

    private function parseBoost(): ?string
    {
        $lexeme = $this->consume();
        if ($lexeme === null) {
            return null;
        }
        $value = self::parseInt($lexeme['str']);
        if ($value === null) {
            self::error('boost must be numeric', $lexeme);
        }
        $this->currentClause['boost'] = $value;

        return $this->afterClausePart();
    }

    private function afterClausePart(): ?string
    {
        $next = $this->peek();
        if ($next === null) {
            $this->nextClause();

            return null;
        }
        switch ($next['type']) {
            case QueryLexer::TERM:
                $this->nextClause();

                return 'parseTerm';
            case QueryLexer::FIELD:
                $this->nextClause();

                return 'parseField';
            case QueryLexer::EDIT_DISTANCE:
                return 'parseEditDistance';
            case QueryLexer::BOOST:
                return 'parseBoost';
            case QueryLexer::PRESENCE:
                $this->nextClause();

                return 'parsePresence';
            default:
                self::error("Unexpected lexeme type '{$next['type']}'", $next);
        }
    }

    /** parseInt(str, 10); the lexer only hands over runs of ASCII digits. */
    private static function parseInt(string $str): int|float|null
    {
        if (preg_match('/\A[\t\n\x{0B}\f\r \x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]*([+-]?\d+)/u', $str, $m) !== 1) {
            return null;
        }

        return $m[1] + 0; // a float when the digits do not fit an integer, as in JavaScript
    }
}
