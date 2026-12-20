<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Builds a minimal TokenSet from words given in sorted order, like
 * lunr.TokenSet.Builder.
 */
final class TokenSetBuilder
{
    public readonly TokenSet $root;

    /** @var list<string> previous word, one JavaScript code unit per element */
    private array $previousWord = [];

    private string $previousOriginal = '';

    /** @var list<array{TokenSet, string, TokenSet}> */
    private array $uncheckedNodes = [];

    /** @var array<string, TokenSet> */
    private array $minimizedNodes = [];

    public function __construct()
    {
        $this->root = new TokenSet();
    }

    public function insert(string $word): void
    {
        if (Util::jsLess($word, $this->previousOriginal)) {
            throw new LunrException('Out of order word insertion');
        }
        $this->previousOriginal = $word;
        $chars = $word === '' ? [] : mb_str_split(Util::toUnits($word), 1, 'UTF-8');
        $commonPrefix = 0;
        $limit = min(count($chars), count($this->previousWord));
        while ($commonPrefix < $limit && $chars[$commonPrefix] === $this->previousWord[$commonPrefix]) {
            $commonPrefix++;
        }

        $this->minimize($commonPrefix);
        $node = $this->uncheckedNodes === [] ? $this->root : $this->uncheckedNodes[count($this->uncheckedNodes) - 1][2];

        $n = count($chars);
        for ($i = $commonPrefix; $i < $n; $i++) {
            $next = new TokenSet();
            $char = $chars[$i];
            $node->edges[$char] = $next;
            $this->uncheckedNodes[] = [$node, $char, $next];
            $node = $next;
        }
        $node->final = true;
        $this->previousWord = $chars;
    }

    public function finish(): void
    {
        $this->minimize(0);
    }

    private function minimize(int $downTo): void
    {
        for ($i = count($this->uncheckedNodes) - 1; $i >= $downTo; $i--) {
            [$parent, $char, $child] = $this->uncheckedNodes[$i];
            $key = (string) $child;
            if (isset($this->minimizedNodes[$key])) {
                $parent->edges[$char] = $this->minimizedNodes[$key];
            } else {
                $child->strCache = $key;
                $this->minimizedNodes[$key] = $child;
            }
            array_pop($this->uncheckedNodes);
        }
    }
}
