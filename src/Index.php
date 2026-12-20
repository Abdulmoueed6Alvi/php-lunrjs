<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A built index that can be searched and saved, like lunr.Index. Its JSON is
 * the same text as JSON.stringify(idx) from lunr.js 2.3.9, so
 * lunr.Index.load() can read it in the browser, and Index::load() reads
 * indexes made by lunr.js.
 */
final class Index implements \JsonSerializable, JsWritable
{
    /**
     * @param array<array-key, array<array-key, mixed>> $invertedIndex term => posting
     * @param array<string, Vector> $fieldVectors field ref => vector
     * @param list<string> $fields
     */
    public function __construct(
        private array $invertedIndex,
        private array $fieldVectors,
        public readonly TokenSet $tokenSet,
        public readonly array $fields,
        public readonly Pipeline $pipeline,
    ) {
    }

    /**
     * Searches with lunr's query syntax and returns results, best first.
     *
     * @return list<Result>
     * @throws QueryParseException for a query that cannot be parsed
     */
    public function search(string $queryString): array
    {
        return $this->query(static function (Query $q) use ($queryString): void {
            (new QueryParser($queryString, $q))->parse();
        });
    }

    /**
     * Runs a query built by $fn(Query $q) (see Query::term()).
     *
     * @return list<Result>
     */
    public function query(callable $fn): array
    {
        $q = new Query($this->fields);
        $matchingFields = [];
        $queryVectors = [];
        $termFieldCache = [];
        $requiredMatches = [];
        $prohibitedMatches = [];

        foreach ($this->fields as $f) {
            $queryVectors["\0" . $f] = new Vector();
        }
        $fn($q);

        foreach ($q->clauses as $clause) {
            $clauseMatches = DocSet::emptySet();
            $terms = $clause->usePipeline
                ? $this->pipeline->runString($clause->term, ['fields' => $clause->fields])
                : [$clause->term];

            foreach ($terms as $term) {
                $clause->term = $term;
                $expandedTerms = $this->tokenSet->intersect(TokenSet::fromClause($clause))->toArray();

                if ($expandedTerms === [] && $clause->presence === Query::REQUIRED) {
                    foreach ($clause->fields as $f) {
                        $requiredMatches["\0" . $f] = DocSet::emptySet();
                    }
                    break;
                }

                foreach ($expandedTerms as $expandedTerm) {
                    $posting = $this->invertedIndex[$expandedTerm];
                    $termIndex = $posting['_index'];

                    foreach ($clause->fields as $field) {
                        $fieldPosting = $posting[$field] ?? [];
                        $matchingRefs = Util::jsKeys($fieldPosting);
                        $termField = $expandedTerm . '/' . $field;
                        $matchingSet = new DocSet($matchingRefs);

                        if ($clause->presence === Query::REQUIRED) {
                            $clauseMatches = $clauseMatches->union($matchingSet);
                            $requiredMatches["\0" . $field] ??= DocSet::complete();
                        }

                        if ($clause->presence === Query::PROHIBITED) {
                            $prohibitedMatches["\0" . $field] ??= DocSet::emptySet();
                            $prohibitedMatches["\0" . $field] = $prohibitedMatches["\0" . $field]->union($matchingSet);
                            continue;
                        }

                        $queryVectors["\0" . $field]->upsert($termIndex, $clause->boost, static fn ($a, $b) => $a + $b);

                        if (isset($termFieldCache["\0" . $termField])) {
                            continue;
                        }

                        foreach ($matchingRefs as $docRef) {
                            $fieldRef = $field . '/' . $docRef;
                            $metadata = $fieldPosting[$docRef];
                            if (isset($matchingFields[$fieldRef])) {
                                $matchingFields[$fieldRef]->add($expandedTerm, $field, $metadata);
                            } else {
                                $matchingFields[$fieldRef] = new MatchData($expandedTerm, $field, $metadata);
                            }
                        }
                        $termFieldCache["\0" . $termField] = true;
                    }
                }
            }

            if ($clause->presence === Query::REQUIRED) {
                foreach ($clause->fields as $field) {
                    $current = $requiredMatches["\0" . $field] ?? null;
                    if ($current === null) {
                        throw new \TypeError("no required matches recorded for field '{$field}'");
                    }
                    $requiredMatches["\0" . $field] = $current->intersect($clauseMatches);
                }
            }
        }

        $allRequired = DocSet::complete();
        $allProhibited = DocSet::emptySet();
        foreach ($this->fields as $field) {
            if (isset($requiredMatches["\0" . $field])) {
                $allRequired = $allRequired->intersect($requiredMatches["\0" . $field]);
            }
            if (isset($prohibitedMatches["\0" . $field])) {
                $allProhibited = $allProhibited->union($prohibitedMatches["\0" . $field]);
            }
        }

        $matchingFieldRefs = array_map('strval', array_keys($matchingFields));
        if ($q->isNegated()) {
            $matchingFieldRefs = array_map('strval', array_keys($this->fieldVectors));
            foreach ($matchingFieldRefs as $ref) {
                $matchingFields[$ref] = new MatchData();
            }
        }

        $results = [];
        $matches = [];
        foreach ($matchingFieldRefs as $ref) {
            $fieldRef = FieldRef::fromString($ref);
            $docRef = $fieldRef->docRef;
            if (!$allRequired->contains($docRef) || $allProhibited->contains($docRef)) {
                continue;
            }
            $fieldVector = $this->fieldVectors[$ref];
            $score = $queryVectors["\0" . $fieldRef->fieldName]->similarity($fieldVector);
            if (isset($matches["\0" . $docRef])) {
                $docMatch = $matches["\0" . $docRef];
                $docMatch->score += $score;
                $docMatch->matchData->combine($matchingFields[$ref]);
            } else {
                $match = new Result($docRef, $score, $matchingFields[$ref]);
                $matches["\0" . $docRef] = $match;
                $results[] = $match;
            }
        }

        // A stable sort (PHP 8), best score first, as in lunr.js.
        usort($results, static fn (Result $a, Result $b): int => $b->score <=> $a->score);

        return $results;
    }

    /** For json_encode(): the index in lunr.js's form. Use toJson() for JSON.stringify's exact text. */
    public function jsonSerialize(): mixed
    {
        return json_decode($this->toJson(), false, 512, JSON_THROW_ON_ERROR);
    }

    /** @internal the index in lunr.js's serialised form, ready for JsonWriter */
    public function toJsValue(): JsonObject
    {
        $inverted = [];
        foreach (Util::jsSort(array_map('strval', array_keys($this->invertedIndex))) as $term) {
            $inverted[] = [$term, new JsonObject($this->invertedIndex[$term], 2)];
        }
        $vectors = [];
        foreach ($this->fieldVectors as $ref => $vector) {
            $vectors[] = [(string) $ref, $vector->elements()];
        }

        return new JsonObject([
            'version' => Lunr::VERSION,
            'fields' => $this->fields,
            'fieldVectors' => $vectors,
            'invertedIndex' => $inverted,
            'pipeline' => $this->pipeline->toArray(),
        ]);
    }

    /** The same JSON text as JSON.stringify(idx) in lunr.js. */
    public function toJson(): string
    {
        return JsonWriter::generate($this);
    }

    /**
     * The index as nested PHP arrays (lunr.js's serialised form, parsed).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return json_decode($this->toJson(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Loads an index saved by lunr.js (or by this library): a JSON string or
     * the decoded array.
     *
     * @param string|array<string, mixed> $serialized
     */
    public static function load(string|array $serialized): self
    {
        if (is_string($serialized)) {
            $serialized = json_decode($serialized, true, 512, JSON_THROW_ON_ERROR);
        }
        Lunr::registerDefaults();
        if (($serialized['version'] ?? null) !== Lunr::VERSION) {
            Pipeline::warn(sprintf(
                "Version mismatch when loading serialised index. Current version of lunr '%s' does not match serialized index '%s'",
                Lunr::VERSION,
                Util::asString($serialized['version'] ?? null)
            ));
        }

        $fieldVectors = [];
        foreach ($serialized['fieldVectors'] as [$ref, $elements]) {
            $fieldVectors[(string) $ref] = new Vector($elements);
        }

        $invertedIndex = [];
        $builder = new TokenSetBuilder();
        foreach ($serialized['invertedIndex'] as [$term, $posting]) {
            $term = (string) $term;
            $builder->insert($term);
            $invertedIndex[$term] = $posting;
        }
        $builder->finish();

        return new self(
            $invertedIndex,
            $fieldVectors,
            $builder->root,
            array_map('strval', $serialized['fields']),
            Pipeline::load($serialized['pipeline'])
        );
    }
}
