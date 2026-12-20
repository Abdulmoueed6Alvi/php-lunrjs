<?php

declare(strict_types=1);

namespace Lunrjs;

/** One clause of a Query, like the clause objects of lunr.Query. */
final class Clause
{
    public string $term = '';

    /** @var list<string>|null */
    public ?array $fields = null;

    public int|float|null $boost = null;

    public ?bool $usePipeline = null;

    public ?int $wildcard = null;

    public ?int $presence = null;

    public int|float|null $editDistance = null;

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = [
            'term' => $this->term,
            'fields' => $this->fields,
            'boost' => $this->boost,
            'usePipeline' => $this->usePipeline,
            'wildcard' => $this->wildcard,
            'presence' => $this->presence,
        ];
        if ($this->editDistance !== null) {
            $out['editDistance'] = $this->editDistance;
        }

        return $out;
    }
}
