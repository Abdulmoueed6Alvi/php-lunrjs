<?php

declare(strict_types=1);

namespace Lunrjs\Tests;

use Lunrjs\Builder;
use Lunrjs\Index;
use Lunrjs\JsonWriter;
use Lunrjs\Lunr;
use Lunrjs\Query;
use Lunrjs\QueryParseException;
use PHPUnit\Framework\TestCase;

/**
 * Builds random indexes and runs random queries in both this library and
 * lunr.js 2.3.9 (tests/js/compat.mjs on Node.js), and checks that the index
 * JSON is the same text, the results are the same, and each side loads the
 * other's index. Skipped when Node.js or tests/js/node_modules/lunr is
 * missing (install with: cd tests/js && npm install), unless
 * LUNRJS_REQUIRE_JS=1, as CI sets.
 */
final class JsCompatTest extends TestCase
{
    private const WORDS = [
        'running', 'runs', 'runner', 'run', 'ran', 'connection', 'connections', 'connected', 'connecting',
        'relational', 'conditional', 'generalization', 'happiness', 'hopeful', 'caresses', 'ponies',
        'ties', 'caress', 'cats', 'feed', 'agreed', 'plastered', 'motoring', 'sing', 'conflated', 'troubled',
        'sized', 'hopping', 'tanned', 'falling', 'hissing', 'fizzed', 'failing', 'filing', 'happy', 'sky', 'yes',
        'yellow', 'yelling', 'year', 'yearly', 'y', 'yy', 'plant', 'plants', 'planted', 'planting', 'water', 'waters',
        'watering', 'fish', 'fishes', 'fishing', 'swim', 'swimming', 'grow', 'grows', 'growth', 'green',
        'electricity', 'electrical', 'electric', 'generate', 'generator', 'general', '2023', '42', '007', '1',
        '12', '2', 'c++', 'node.js', 'e-mail', 'state-of-the-art', '...', '!!!', '---', 'naïve', 'café', 'straße',
        'Σίσυφος', 'ΣΑΣ', 'résumé', 'İstanbul', 'the', 'and', 'a', 'is', 'constructor', '__proto__', 'toString',
        'a*b', 'star*', 'über', 'éclair', '😀', '🎉hello', 'zoo', 'zoom', 'zoology', 'adoption', 'adopted',
        'rational', 'national', 'nationalize', 'hopefulness', 'goodness', 'argument', 'arguing',
        '_under_', 'x_y', 'ok', 'Ok', 'OK', '😀ed', '😀😀ing', '🎉🎉s', '𝒳yz', 'y😀ying', '😀😀', 'a😀b', 'ΟΔΟΣ', 'λόγος',
        'اردو', '東京', 'don\'t', 'ﬁle', 'ǅemal', '1e3', '0x1f', 'ǈ',
    ];

    private const FIELD_SETS = [['title', 'body'], ['body'], ['title', 'body', 'tags'], ['1', 'name'], ['text', '20', 'title']];

    protected function setUp(): void
    {
        $haveNode = trim((string) shell_exec('command -v node 2>/dev/null')) !== '';
        if (!$haveNode || !is_dir(__DIR__ . '/js/node_modules/lunr')) {
            if (getenv('LUNRJS_REQUIRE_JS') === '1') {
                throw new \RuntimeException('Node.js and tests/js/node_modules/lunr are required');
            }
            $this->markTestSkipped('Node.js or the lunr npm package is not installed (run npm install in tests/js)');
        }
    }

    public function testRandomIndexesAndQueries(): void
    {
        $this->checkScenarios($this->scenarios(1, 60), 'seed 1');
    }

    public function testMoreRandomIndexesAndQueries(): void
    {
        $this->checkScenarios($this->scenarios(2024, 60), 'seed 2024');
    }

    public function testSeedSweep(): void
    {
        foreach ([3, 4, 5, 99] as $seed) {
            $this->checkScenarios($this->scenarios($seed, 40), "seed {$seed}");
        }
    }

    public function testLargerIndex(): void
    {
        mt_srand(7);
        $scenario = $this->randomScenario();
        $scenario['docs'] = [];
        for ($i = 0; $i < 300; $i++) {
            $tags = [];
            for ($t = mt_rand(0, 3); $t > 0; $t--) {
                $tags[] = $this->word();
            }
            $scenario['docs'][] = ['doc' => ['id' => $i, 'title' => $this->sentence(1, 6), 'body' => $this->sentence(5, 40), 'tags' => $tags]];
        }
        $scenario['fields'] = [['name' => 'title', 'boost' => 10], ['name' => 'body'], ['name' => 'tags']];
        $scenario['whitelist'] = ['position'];
        $scenario['queries'] = [];
        for ($i = 0; $i < 60; $i++) {
            $scenario['queries'][] = $this->randomQuery(['title', 'body', 'tags']);
        }
        $this->checkScenarios([$scenario], 'large');
    }

    /** @return list<array<string, mixed>> */
    private function scenarios(int $seed, int $count): array
    {
        mt_srand($seed);
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $this->randomScenario();
        }

        return $out;
    }

    private function chance(float $p): bool
    {
        return mt_rand() / mt_getrandmax() < $p;
    }

    /**
     * @template T
     * @param list<T> $list
     * @return T
     */
    private function pick(array $list): mixed
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    private function word(): string
    {
        return $this->pick(self::WORDS);
    }

    private function sentence(int $min = 0, int $max = 12): string
    {
        $seps = [' ', ' ', ' ', '-', '  ', "\t", ' - ', "\u{00A0}", "\n", "\u{3000}"];
        $out = '';
        for ($i = 0, $n = mt_rand($min, $max); $i < $n; $i++) {
            $w = $this->word();
            if ($this->chance(0.2)) {
                $w = mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1);
            }
            if ($this->chance(0.05)) {
                $w = mb_strtoupper($w);
            }
            $out .= ($i === 0 ? '' : $this->pick($seps)) . $w;
        }

        return $out;
    }

    private function fieldValue(): mixed
    {
        switch (mt_rand(0, 13)) {
            case 0:
                return null;
            case 1:
                $list = [];
                for ($n = mt_rand(0, 3); $n > 0; $n--) {
                    $list[] = $this->word();
                }

                return $list;
            case 2:
                return mt_rand(0, 3000);
            case 3:
                return '';
            case 4:
                return $this->pick([1.5, 0.1, 1e21, 2.5e-7, -3.25, true, false]);
            case 5:
                return [$this->word(), mt_rand(0, 9), null, $this->word()];
            default:
                return $this->sentence();
        }
    }

    /** @return array<string, mixed> */
    private function randomScenario(): array
    {
        $names = $this->pick(self::FIELD_SETS);
        $fields = [];
        foreach ($names as $n) {
            $f = ['name' => $n];
            if ($this->chance(0.5)) {
                $f['boost'] = $this->pick([1, 2, 5, 10, 2.5, 0]);
            }
            $fields[] = $f;
        }
        if ($this->chance(0.3)) {
            $fields[] = ['name' => 'summary', 'from' => 'abstract'];
        }
        $docs = [];
        for ($i = 0, $n = mt_rand(1, 14); $i < $n; $i++) {
            $refs = [mt_rand(0, 30), 'doc-' . mt_rand(0, 30), (string) mt_rand(0, 30), 'x/' . mt_rand(0, 8), 'é' . mt_rand(0, 3)];
            $doc = ['id' => $this->pick($refs)];
            if ($this->chance(0.5)) {
                $doc['id'] = mt_rand(0, 30);
            }
            foreach ($names as $name) {
                $doc[$name] = $this->fieldValue();
            }
            $doc['abstract'] = $this->sentence(0, 6);
            $d = ['doc' => $doc];
            if ($this->chance(0.2)) {
                $d['boost'] = $this->pick([0.5, 2, 3]);
            }
            $docs[] = $d;
        }
        $scenario = [
            'fields' => $fields,
            'docs' => $docs,
            'whitelist' => $this->pick([[], ['position'], ['position', 'index'], ['fields'], ['position', 'nothing']]),
        ];
        if ($this->chance(0.2)) {
            $scenario['b'] = $this->pick([0, 0.5, 1, 1.5, -1]);
        }
        if ($this->chance(0.2)) {
            $scenario['k1'] = $this->pick([0.5, 2, 1.2]);
        }
        $allNames = array_map(static fn ($f) => $f['name'], $fields);
        $queries = [];
        for ($i = 0; $i < 12; $i++) {
            $queries[] = $this->randomQuery($allNames);
        }
        for ($i = 0; $i < 3; $i++) {
            $queries[] = $this->randomClauses($allNames);
        }
        $scenario['queries'] = $queries;

        return $scenario;
    }

    private function randomTerm(): string
    {
        $w = $this->word();
        if ($this->chance(0.3)) {
            $w = mb_substr($w, 0, mt_rand(1, max(mb_strlen($w), 1)));
        }

        return match (mt_rand(0, 9)) {
            0 => "{$w}*",
            1 => "*{$w}",
            2 => mb_substr($w, 0, 2) . '*' . mb_substr($w, 3),
            3 => "{$w}~" . mt_rand(0, 2),
            4 => "{$w}^" . mt_rand(0, 12),
            default => $w,
        };
    }

    /** @param list<string> $fields */
    private function randomQuery(array $fields): string
    {
        $oddities = ['', ' ', 'unknown:foo', 'foo~', 'foo^', 'title:', '+', '-', ':foo', 'foo:bar',
            '\\:colon', 'a\\ b', '+-x', '--x', 'x^2~1', 'x~1^3', '~', '^', '*', '**', '\\', '+\\', '😀:x', 'x^😀'];
        if ($this->chance(0.15)) {
            return $this->pick($oddities);
        }
        $parts = [];
        for ($i = 0, $n = mt_rand(1, 4); $i < $n; $i++) {
            $part = $this->randomTerm();
            if ($this->chance(0.25)) {
                $part = $this->pick($fields) . ':' . $part;
            }
            if ($this->chance(0.3)) {
                $part = $this->pick(['+', '-']) . $part;
            }
            $parts[] = $part;
        }

        return implode(' ', $parts);
    }

    /**
     * @param list<string> $fields
     * @return list<array<string, mixed>>
     */
    private function randomClauses(array $fields): array
    {
        $clauses = [];
        for ($i = 0, $n = mt_rand(1, 3); $i < $n; $i++) {
            $options = [];
            if ($this->chance(0.4)) {
                $shuffled = $fields;
                for ($j = count($shuffled) - 1; $j > 0; $j--) {
                    $k = mt_rand(0, $j);
                    [$shuffled[$j], $shuffled[$k]] = [$shuffled[$k], $shuffled[$j]];
                }
                $options['fields'] = array_slice($shuffled, 0, mt_rand(1, count($fields)));
            }
            if ($this->chance(0.3)) {
                $options['boost'] = mt_rand(1, 10);
            }
            if ($this->chance(0.3)) {
                $options['wildcard'] = mt_rand(0, 3);
            }
            if ($this->chance(0.4)) {
                $options['presence'] = mt_rand(1, 3);
            }
            if ($this->chance(0.2)) {
                $options['editDistance'] = mt_rand(0, 2);
            }
            if ($this->chance(0.2)) {
                $options['usePipeline'] = false;
            }
            $clauses[] = ['term' => mb_strtolower($this->word()), 'options' => $options ?: new \stdClass()];
        }

        return $clauses;
    }

    /** @param array<string, mixed> $scenario */
    private static function buildPhp(array $scenario): Index
    {
        return Lunr::build(static function (Builder $b) use ($scenario): void {
            $b->ref('id');
            foreach ($scenario['fields'] as $f) {
                $attrs = [];
                if (array_key_exists('boost', $f)) {
                    $attrs['boost'] = $f['boost'];
                }
                if (isset($f['from'])) {
                    $from = $f['from'];
                    $attrs['extractor'] = static fn (array $doc) => $doc[$from] ?? null;
                }
                $b->field($f['name'], $attrs);
            }
            if (array_key_exists('b', $scenario)) {
                $b->b($scenario['b']);
            }
            if (array_key_exists('k1', $scenario)) {
                $b->k1($scenario['k1']);
            }
            $b->metadataWhitelist = $scenario['whitelist'];
            foreach ($scenario['docs'] as $d) {
                $b->add($d['doc'], array_key_exists('boost', $d) ? ['boost' => $d['boost']] : null);
            }
        });
    }

    /**
     * @param list<string|list<array<string, mixed>>> $queries
     * @return list<array<string, mixed>>
     */
    private static function phpQueries(Index $index, array $queries): array
    {
        $out = [];
        foreach ($queries as $q) {
            try {
                if (is_string($q)) {
                    $results = $index->search($q);
                } else {
                    $results = $index->query(static function (Query $query) use ($q): void {
                        foreach ($q as $c) {
                            $query->term($c['term'], (array) $c['options']);
                        }
                    });
                }
                $out[] = ['results' => $results];
            } catch (QueryParseException $e) {
                $out[] = ['error' => ['message' => $e->getMessage(), 'start' => $e->start, 'end' => $e->end]];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function runJs(array $scenarios): array
    {
        $process = proc_open(['node', 'compat.mjs'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, __DIR__ . '/js');
        fwrite($pipes[0], JsonWriter::generate($scenarios));
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new \RuntimeException("compat.mjs failed: {$err}");
        }

        return json_decode((string) $out, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Compares query outcomes as JSON text (so key order counts), with scores
     * allowed to differ by 1e-12.
     *
     * @param list<array<string, mixed>> $expected parsed JS output
     * @param list<array<string, mixed>> $actual PHP output
     */
    private function assertSameQueries(array $expected, array $actual, string $context): void
    {
        foreach ($expected as $i => $exp) {
            $act = json_decode(JsonWriter::generate($actual[$i]), true, 512, JSON_THROW_ON_ERROR);
            if (isset($exp['error'])) {
                $this->assertSame($exp['error'], $act['error'] ?? null, "{$context} query {$i}");
                continue;
            }
            $this->assertFalse(isset($act['error']), "{$context} query {$i}: PHP raised " . json_encode($act['error'] ?? null));
            $this->assertSame(array_column($exp['results'], 'ref'), array_column($act['results'], 'ref'), "{$context} query {$i} order");
            foreach ($exp['results'] as $j => $e) {
                $a = $act['results'][$j];
                $this->assertEqualsWithDelta($e['score'], $a['score'], 1e-12, "{$context} query {$i} score {$e['ref']}");
                $this->assertSame(
                    JsonWriter::generate($e['matchData']),
                    JsonWriter::generate($a['matchData']),
                    "{$context} query {$i} matchData {$e['ref']}"
                );
            }
        }
    }

    /** @param list<array<string, mixed>> $scenarios */
    private function checkScenarios(array $scenarios, string $label): void
    {
        $expected = self::runJs($scenarios);
        $loads = [];
        foreach ($scenarios as $i => $scenario) {
            $index = self::buildPhp($scenario);
            $json = $index->toJson();
            $this->assertSame($expected[$i]['index'], $json, "{$label} scenario {$i}: index JSON");
            $this->assertSameQueries($expected[$i]['queries'], self::phpQueries($index, $scenario['queries']), "{$label} scenario {$i}");

            // PHP reads the index lunr.js wrote and answers the same.
            $loaded = Index::load($expected[$i]['index']);
            $this->assertSame($expected[$i]['index'], $loaded->toJson(), "{$label} scenario {$i}: load round trip");
            $this->assertSameQueries($expected[$i]['queries'], self::phpQueries($loaded, $scenario['queries']), "{$label} scenario {$i} loaded");
            $loads[] = ['load' => $json, 'queries' => $scenario['queries']];
        }

        // lunr.js reads the index PHP wrote and answers the same.
        $fromJs = self::runJs($loads);
        foreach ($loads as $i => $l) {
            $this->assertSame($l['load'], $fromJs[$i]['roundtrip'], "{$label} scenario {$i}: JS round trip");
            $this->assertSame(
                JsonWriter::generate($expected[$i]['queries']),
                JsonWriter::generate($fromJs[$i]['queries']),
                "{$label} scenario {$i}: JS on PHP's index"
            );
        }
    }
}
