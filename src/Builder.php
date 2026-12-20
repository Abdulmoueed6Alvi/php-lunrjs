<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Collects documents and builds an Index, like lunr.Builder.
 *
 *     $builder = new Builder();
 *     $builder->ref('id');
 *     $builder->field('title', ['boost' => 10]);
 *     $builder->field('body');
 *     foreach ($docs as $doc) {
 *         $builder->add($doc);
 *     }
 *     $index = $builder->build();
 *
 * A new Builder has empty pipelines, like new lunr.Builder() in JavaScript.
 * Lunr::build() sets up lunr's default pipelines.
 */
final class Builder
{
    public readonly Pipeline $pipeline;

    public readonly Pipeline $searchPipeline;

    /**
     * Splits field values into tokens: fn(mixed $value, array $metadata): list<Token>.
     *
     * @var \Closure(mixed, array<string, mixed>): list<Token>
     */
    public \Closure $tokenizer;

    /** @var list<string> token metadata keys kept in the index, e.g. ["position"] */
    public array $metadataWhitelist = [];

    public int $documentCount = 0;

    private string $ref = 'id';

    /** @var array<string, array<string, mixed>> keys are "\0" . field name */
    private array $fields = [];

    /** @var list<string> */
    private array $fieldNames = [];

    /** @var array<string, array<string, mixed>> keys are "\0" . doc ref */
    private array $documents = [];

    /** @var array<array-key, array<array-key, mixed>> term => posting */
    private array $invertedIndex = [];

    /** @var array<string, array<array-key, int>> field ref => term => count */
    private array $fieldTermFrequencies = [];

    /** @var array<string, int> field ref => length */
    private array $fieldLengths = [];

    private float|int $b = 0.75;

    private float|int $k1 = 1.2;

    private int $termIndex = 0;

    public function __construct()
    {
        $this->pipeline = new Pipeline();
        $this->searchPipeline = new Pipeline();
        $this->tokenizer = static fn (mixed $value, ?array $metadata = null): array => Tokenizer::tokenize($value, $metadata);
    }

    /** Sets the document field used as each document's ref (default "id"). */
    public function ref(string $ref): self
    {
        $this->ref = $ref;

        return $this;
    }

    /**
     * Adds a field to index. Attributes: "boost" (number) and "extractor" (a
     * callable that takes the document and returns the field's value).
     *
     * @param array<string, mixed> $attributes
     */
    public function field(string $fieldName, array $attributes = []): self
    {
        if (str_contains($fieldName, '/')) {
            throw new \RangeException("Field '{$fieldName}' contains illegal character '/'");
        }
        if (!isset($this->fields["\0" . $fieldName])) {
            $this->fieldNames = Util::jsKeys(array_flip(array_merge($this->fieldNames, [$fieldName])));
        }
        $this->fields["\0" . $fieldName] = $attributes;

        return $this;
    }

    /** @return list<string> the field names, in the order lunr.js uses */
    public function fields(): array
    {
        return $this->fieldNames;
    }

    /** How much field length affects scores, from 0 to 1 (default 0.75). */
    public function b(float|int $number): self
    {
        $this->b = $number < 0 ? 0 : ($number > 1 ? 1 : $number);

        return $this;
    }

    /** How fast repeated terms stop adding to the score (default 1.2). */
    public function k1(float|int $number): self
    {
        $this->k1 = $number;

        return $this;
    }

    /**
     * Adds a document: an array, an ArrayAccess object or an object with public
     * properties. Attributes: "boost" (number) raises all of its scores.
     *
     * @param array<string, mixed>|null $attributes
     */
    public function add(mixed $doc, ?array $attributes = null): self
    {
        $refValue = Util::fetch($doc, $this->ref);
        $docRef = $refValue instanceof Missing ? 'undefined' : ($refValue === null ? 'null' : Util::asString($refValue));
        $fieldNames = $this->fieldNames;
        $this->documents["\0" . $docRef] = $attributes ?? [];
        $this->documentCount += 1;

        foreach ($fieldNames as $fieldName) {
            $extractor = $this->fields["\0" . $fieldName]['extractor'] ?? null;
            $value = $extractor !== null ? $extractor($doc) : Util::fetch($doc, $fieldName);
            $tokens = ($this->tokenizer)($value, ['fields' => [$fieldName]]);
            $terms = $this->pipeline->run($tokens);
            $fieldRef = (string) new FieldRef($docRef, $fieldName);
            $fieldTerms = [];
            $this->fieldLengths[$fieldRef] = count($terms);

            foreach ($terms as $token) {
                $term = (string) $token;
                $fieldTerms[$term] = ($fieldTerms[$term] ?? 0) + 1;

                if (!array_key_exists($term, $this->invertedIndex)) {
                    $posting = ['_index' => $this->termIndex];
                    $this->termIndex += 1;
                    foreach ($fieldNames as $f) {
                        $posting[$f] = [];
                    }
                    $this->invertedIndex[$term] = $posting;
                }

                $docEntry = &$this->invertedIndex[$term][$fieldName][$docRef];
                $docEntry ??= [];
                foreach ($this->metadataWhitelist as $key) {
                    $docEntry[$key][] = array_key_exists($key, $token->metadata) ? $token->metadata[$key] : null;
                }
                unset($docEntry);
            }
            $this->fieldTermFrequencies[$fieldRef] = $fieldTerms;
        }

        return $this;
    }

    public function build(): Index
    {
        $averageFieldLength = $this->averageFieldLengths();
        $fieldVectors = $this->createFieldVectors($averageFieldLength);
        $terms = Util::jsSort(array_map('strval', array_keys($this->invertedIndex)));
        $tokenSet = TokenSet::fromArray($terms);

        return new Index($this->invertedIndex, $fieldVectors, $tokenSet, $this->fieldNames, $this->searchPipeline);
    }

    /** Applies a plugin: calls it with the builder and any extra arguments. */
    public function use(callable $plugin, mixed ...$args): self
    {
        $plugin($this, ...$args);

        return $this;
    }

    /** @return array<string, float> */
    private function averageFieldLengths(): array
    {
        $accumulator = [];
        $documentsWithField = [];
        foreach ($this->fieldLengths as $ref => $length) {
            $field = "\0" . FieldRef::fromString((string) $ref)->fieldName;
            $documentsWithField[$field] = ($documentsWithField[$field] ?? 0) + 1;
            $accumulator[$field] = ($accumulator[$field] ?? 0) + $length;
        }
        $out = [];
        foreach ($this->fieldNames as $name) {
            $k = "\0" . $name;
            $out[$k] = isset($documentsWithField[$k]) ? $accumulator[$k] / $documentsWithField[$k] : NAN;
        }

        return $out;
    }

    /**
     * @param array<string, float> $averageFieldLength
     * @return array<string, Vector>
     */
    private function createFieldVectors(array $averageFieldLength): array
    {
        $fieldVectors = [];
        $idfCache = [];
        foreach ($this->fieldTermFrequencies as $ref => $termFrequencies) {
            $ref = (string) $ref;
            $fieldRef = FieldRef::fromString($ref);
            $fieldName = $fieldRef->fieldName;
            $fieldLength = $this->fieldLengths[$ref];
            $vector = new Vector();
            $fieldBoost = $this->fields["\0" . $fieldName]['boost'] ?? 1;
            $docBoost = $this->documents["\0" . $fieldRef->docRef]['boost'] ?? 1;
            if (!$fieldBoost) {
                $fieldBoost = 1; // JavaScript's "|| 1"
            }
            if (!$docBoost) {
                $docBoost = 1;
            }
            $avg = $averageFieldLength["\0" . $fieldName];

            foreach (Util::jsKeys($termFrequencies) as $term) {
                $tf = $termFrequencies[$term];
                $posting = $this->invertedIndex[$term];
                $idf = $idfCache["\0" . $term] ??= Lunr::idf($posting, $this->documentCount);
                $score = fdiv(
                    $idf * (($this->k1 + 1) * $tf),
                    $this->k1 * (1 - $this->b + $this->b * fdiv($fieldLength, $avg)) + $tf
                );
                $score *= $fieldBoost;
                $score *= $docBoost;
                $vector->insert($posting['_index'], Util::jsRound($score * 1000) / 1000);
            }
            $fieldVectors[$ref] = $vector;
        }

        return $fieldVectors;
    }
}
