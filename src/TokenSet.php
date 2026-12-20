<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A finite state automaton over terms, like lunr.TokenSet. It holds the
 * index's terms and expands wildcard and fuzzy query terms against them.
 *
 * Edge labels are single JavaScript code units (see Util::toUnits()), so a
 * character outside the Basic Multilingual Plane takes two edges, as in
 * lunr.js.
 */
final class TokenSet
{
    private static int $nextId = 1;

    public bool $final = false;

    /** @var array<array-key, TokenSet> edge label => node (PHP may store digit labels as ints) */
    public array $edges = [];

    public ?string $strCache = null;

    public readonly int $id;

    public function __construct()
    {
        $this->id = self::$nextId++;
    }

    /**
     * Builds a minimal set from words in sorted order.
     *
     * @param list<string> $words
     */
    public static function fromArray(array $words): self
    {
        $builder = new TokenSetBuilder();
        foreach ($words as $w) {
            $builder->insert($w);
        }
        $builder->finish();

        return $builder->root;
    }

    public static function fromClause(Clause $clause): self
    {
        if ($clause->editDistance !== null) {
            return self::fromFuzzyString($clause->term, (int) $clause->editDistance);
        }

        return self::fromString($clause->term);
    }

    public static function fromFuzzyString(string $word, int $editDistance): self
    {
        $root = new self();
        $stack = [[$root, $editDistance, mb_str_split(Util::toUnits($word), 1, 'UTF-8')]];
        while ($stack !== []) {
            [$node, $edits, $str] = array_pop($stack);
            $len = count($str);

            if ($len > 0) {
                $char = $str[0];
                $noEdit = $node->edges[$char] ??= new self();
                if ($len === 1) {
                    $noEdit->final = true;
                }
                $stack[] = [$noEdit, $edits, array_slice($str, 1)];
            }

            if ($edits === 0) {
                continue;
            }

            $insertion = $node->edges['*'] ??= new self();
            if ($len === 0) {
                $insertion->final = true;
            }
            $stack[] = [$insertion, $edits - 1, $str];

            if ($len > 1) {
                $stack[] = [$node, $edits - 1, array_slice($str, 1)];
            }

            if ($len === 1) {
                $node->final = true;
            }

            if ($len >= 1) {
                $substitution = $node->edges['*'] ??= new self();
                if ($len === 1) {
                    $substitution->final = true;
                }
                $stack[] = [$substitution, $edits - 1, array_slice($str, 1)];
            }

            if ($len > 1) {
                $charA = $str[0];
                $charB = $str[1];
                $transpose = $node->edges[$charB] ??= new self();
                if ($len === 1) {
                    $transpose->final = true;
                }
                $stack[] = [$transpose, $edits - 1, array_merge([$charA], array_slice($str, 2))];
            }
        }

        return $root;
    }

    public static function fromString(string $word): self
    {
        $node = new self();
        $root = $node;
        $chars = $word === '' ? [] : mb_str_split(Util::toUnits($word), 1, 'UTF-8');
        $len = count($chars);
        foreach ($chars as $i => $char) {
            $final = $i === $len - 1;
            if ($char === '*') {
                $node->edges[$char] = $node;
                $node->final = $final;
            } else {
                $next = new self();
                $next->final = $final;
                $node->edges[$char] = $next;
                $node = $next;
            }
        }

        return $root;
    }

    /**
     * The words in this set, in the order lunr.js lists them.
     *
     * @return list<string>
     */
    public function toArray(): array
    {
        $words = [];
        $stack = [['', $this]];
        while ($stack !== []) {
            [$prefix, $node] = array_pop($stack);
            if ($node->final) {
                $words[] = Util::fromUnits($prefix);
            }
            foreach (Util::jsKeys($node->edges) as $edge) {
                $stack[] = [$prefix . $edge, $node->edges[$edge]];
            }
        }

        return $words;
    }

    public function __toString(): string
    {
        if ($this->strCache !== null) {
            return $this->strCache;
        }
        $str = $this->final ? '1' : '0';
        $labels = array_map('strval', array_keys($this->edges));
        sort($labels, SORT_STRING);
        foreach ($labels as $label) {
            $str .= $label . $this->edges[$label]->id;
        }

        return $str;
    }

    /** The words in both sets; "*" edges in $other match any character. */
    public function intersect(TokenSet $other): self
    {
        $output = new self();
        $stack = [[$other, $output, $this]];
        while ($stack !== []) {
            [$qNode, $out, $node] = array_pop($stack);
            $nEdges = Util::jsKeys($node->edges);
            foreach (Util::jsKeys($qNode->edges) as $qEdge) {
                foreach ($nEdges as $nEdge) {
                    if ($nEdge !== $qEdge && $qEdge !== '*') {
                        continue;
                    }
                    $n = $node->edges[$nEdge];
                    $q = $qNode->edges[$qEdge];
                    $final = $n->final && $q->final;
                    if (isset($out->edges[$nEdge])) {
                        $next = $out->edges[$nEdge];
                        $next->final = $next->final || $final;
                    } else {
                        $next = new self();
                        $next->final = $final;
                        $out->edges[$nEdge] = $next;
                    }
                    $stack[] = [$q, $next, $n];
                }
            }
        }

        return $output;
    }
}
