<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A query made of clauses, like lunr.Query. Build one with Index::query():
 *
 *     $index->query(function (Query $q) {
 *         $q->term('plant', ['fields' => ['title'], 'boost' => 10]);
 *         $q->term('water', ['presence' => Query::REQUIRED]);
 *         $q->term('flow', ['wildcard' => Query::WILDCARD_TRAILING]);
 *     });
 */
final class Query
{
    public const WILDCARD = '*';
    public const WILDCARD_NONE = 0;
    public const WILDCARD_LEADING = 1;
    public const WILDCARD_TRAILING = 2;

    public const OPTIONAL = 1;
    public const REQUIRED = 2;
    public const PROHIBITED = 3;

    private const PRESENCE_NAMES = ['optional' => self::OPTIONAL, 'required' => self::REQUIRED, 'prohibited' => self::PROHIBITED];
    private const WILDCARD_NAMES = [
        'none' => self::WILDCARD_NONE, 'leading' => self::WILDCARD_LEADING,
        'trailing' => self::WILDCARD_TRAILING, 'both' => self::WILDCARD_LEADING | self::WILDCARD_TRAILING,
    ];

    /** @var list<Clause> */
    public array $clauses = [];

    /** @param list<string> $allFields */
    public function __construct(public readonly array $allFields)
    {
    }

    /**
     * Adds a clause: a Clause or an array with "term" and the options of term().
     *
     * @param Clause|array<string, mixed> $clause
     */
    public function clause(Clause|array $clause): self
    {
        if (is_array($clause)) {
            $clause = self::buildClause($clause);
        }
        $clause->fields ??= $this->allFields;
        $clause->boost ??= 1;
        $clause->usePipeline ??= true;
        $clause->wildcard ??= self::WILDCARD_NONE;
        if (($clause->wildcard & self::WILDCARD_LEADING) !== 0 && !str_starts_with($clause->term, self::WILDCARD)) {
            $clause->term = '*' . $clause->term;
        }
        if (($clause->wildcard & self::WILDCARD_TRAILING) !== 0 && !str_ends_with($clause->term, self::WILDCARD)) {
            $clause->term .= '*';
        }
        $clause->presence ??= self::OPTIONAL;
        $this->clauses[] = $clause;

        return $this;
    }

    /** True when every clause is prohibited (or there are none). */
    public function isNegated(): bool
    {
        foreach ($this->clauses as $c) {
            if ($c->presence !== self::PROHIBITED) {
                return false;
            }
        }

        return true;
    }

    /**
     * Adds a term, or a list of terms that share the options. Options: fields,
     * boost, usePipeline, wildcard (Query::WILDCARD_* or "none", "leading",
     * "trailing", "both"), presence (Query::OPTIONAL/REQUIRED/PROHIBITED or
     * "optional", "required", "prohibited") and editDistance.
     *
     * @param array<string, mixed> $options
     */
    public function term(mixed $term, array $options = []): self
    {
        if (is_array($term) && array_is_list($term)) {
            foreach ($term as $t) {
                $this->term($t, $options);
            }

            return $this;
        }

        return $this->clause(['term' => Util::asString($term)] + $options);
    }

    /** @param array<string, mixed> $options */
    private static function buildClause(array $options): Clause
    {
        $c = new Clause();
        foreach ($options as $k => $v) {
            switch ($k) {
                case 'term':
                    $c->term = Util::asString($v);
                    break;
                case 'fields':
                    $c->fields = $v === null ? null : array_values(array_map('strval', (array) $v));
                    break;
                case 'boost':
                    $c->boost = $v;
                    break;
                case 'usePipeline':
                case 'use_pipeline':
                    $c->usePipeline = $v === null ? null : (bool) $v;
                    break;
                case 'wildcard':
                    $c->wildcard = is_string($v) ? (self::WILDCARD_NAMES[$v] ?? throw new \InvalidArgumentException("unknown wildcard: {$v}")) : $v;
                    break;
                case 'presence':
                    $c->presence = is_string($v) ? (self::PRESENCE_NAMES[$v] ?? throw new \InvalidArgumentException("unknown presence: {$v}")) : $v;
                    break;
                case 'editDistance':
                case 'edit_distance':
                    $c->editDistance = $v;
                    break;
                default:
                    throw new \InvalidArgumentException("unknown clause option: {$k}");
            }
        }

        return $c;
    }
}
