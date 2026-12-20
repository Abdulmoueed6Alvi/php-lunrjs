<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Which terms matched in which fields of a result, with the metadata that
 * was kept for them (for example positions), like lunr.MatchData.
 * metadata is [term => [field => [key => list of values]]].
 */
final class MatchData implements \JsonSerializable, JsWritable
{
    /** @var array<array-key, array<array-key, array<array-key, list<mixed>>>> */
    public array $metadata = [];

    /** @param array<array-key, list<mixed>>|null $metadata */
    public function __construct(?string $term = null, ?string $field = null, ?array $metadata = null)
    {
        if ($term !== null) {
            $this->metadata[$term] = [(string) $field => $metadata ?? []];
        }
    }

    public function combine(MatchData $other): void
    {
        foreach (Util::jsKeys($other->metadata) as $term) {
            $fields = $other->metadata[$term];
            $this->metadata[$term] ??= [];
            foreach (Util::jsKeys($fields) as $field) {
                $keys = $fields[$field];
                $this->metadata[$term][$field] ??= [];
                foreach (Util::jsKeys($keys) as $key) {
                    $mine = &$this->metadata[$term][$field];
                    $mine[$key] = array_key_exists($key, $mine) ? array_merge($mine[$key], $keys[$key]) : $keys[$key];
                    unset($mine);
                }
            }
        }
    }

    /** @param array<array-key, list<mixed>> $metadata */
    public function add(string $term, string $field, array $metadata): void
    {
        if (!array_key_exists($term, $this->metadata)) {
            $this->metadata[$term] = [$field => $metadata];

            return;
        }
        if (!array_key_exists($field, $this->metadata[$term])) {
            $this->metadata[$term][$field] = $metadata;

            return;
        }
        foreach (Util::jsKeys($metadata) as $key) {
            $mine = &$this->metadata[$term][$field];
            $mine[$key] = array_key_exists($key, $mine) ? array_merge($mine[$key], $metadata[$key]) : $metadata[$key];
            unset($mine);
        }
    }

    /** @internal */
    public function toJsValue(): JsonObject
    {
        return new JsonObject(['metadata' => $this->metadata], 3);
    }

    /** The match data as lunr.js shows it, for json_encode(): {"metadata": {term: {field: {key: [...]}}}}. */
    public function jsonSerialize(): \stdClass
    {
        $metadata = new \stdClass();
        foreach ($this->toArray() as $term => $fields) {
            $fieldsObj = new \stdClass();
            foreach ($fields as $field => $keys) {
                $fieldsObj->{$field} = (object) $keys;
            }
            $metadata->{$term} = $fieldsObj;
        }

        return (object) ['metadata' => $metadata];
    }

    /**
     * The metadata as a plain array, keys as strings in JavaScript order.
     *
     * @return array<string, array<string, array<string, list<mixed>>>>
     */
    public function toArray(): array
    {
        $out = [];
        foreach (Util::jsKeys($this->metadata) as $term) {
            foreach (Util::jsKeys($this->metadata[$term]) as $field) {
                $out[$term][$field] = [];
                foreach (Util::jsKeys($this->metadata[$term][$field]) as $key) {
                    $out[$term][$field][$key] = $this->metadata[$term][$field][$key];
                }
            }
        }

        return $out;
    }
}
