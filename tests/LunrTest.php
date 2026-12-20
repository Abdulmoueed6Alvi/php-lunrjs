<?php

declare(strict_types=1);

namespace Lunrjs\Tests;

use Lunrjs\Builder;
use Lunrjs\Index;
use Lunrjs\Lunr;
use Lunrjs\LunrException;
use Lunrjs\Pipeline;
use Lunrjs\PorterStemmer;
use Lunrjs\Query;
use Lunrjs\QueryParseException;
use Lunrjs\Result;
use Lunrjs\Token;
use Lunrjs\Tokenizer;
use Lunrjs\Util;
use PHPUnit\Framework\TestCase;

final class LunrTest extends TestCase
{
    private const DOCS = [
        ['id' => 1, 'title' => 'Watering plants', 'body' => 'Water garden plants early in the morning.'],
        ['id' => 2, 'title' => 'Starting seeds', 'body' => 'Plant seeds indoors six weeks before the last frost.'],
    ];

    private static function index(): Index
    {
        return Lunr::build(static function (Builder $b): void {
            $b->ref('id');
            $b->field('title', ['boost' => 10]);
            $b->field('body');
            foreach (self::DOCS as $doc) {
                $b->add($doc);
            }
        });
    }

    /** @param list<Result> $results */
    private static function refs(array $results): array
    {
        return array_map(static fn (Result $r) => $r->ref, $results);
    }

    public function testReadmeQuickStart(): void
    {
        $index = self::index();
        $this->assertSame(['1', '2'], self::refs($index->search('plant')));
        $this->assertSame(1.482, $index->search('plant')[0]->score);
        $this->assertSame(2.024, $index->search('water*')[0]->score);
    }

    public function testStemmingFindsOtherFormsOfAWord(): void
    {
        $index = self::index();
        $this->assertSame(['1', '2'], self::refs($index->search('planting')));
        $this->assertSame(['2'], self::refs($index->search('seeding')));
    }

    public function testQuerySyntax(): void
    {
        $index = self::index();
        $this->assertSame(['2'], self::refs($index->search('+plant -water')));
        $this->assertSame(['1'], self::refs($index->search('title:plant')));
        $this->assertSame(['2'], self::refs($index->search('frst~1')));
        $this->assertSame(['2'], self::refs($index->search('*door*')));
        $this->assertSame(['2', '1'], self::refs($index->search('plant seed^10')));
        $this->assertSame([], $index->search('nothing'));
    }

    public function testEmptyQueryReturnsEveryDocumentWithScoreZero(): void
    {
        $results = self::index()->search('');
        $this->assertSame(['1', '2'], self::refs($results));
        $this->assertSame(0, $results[0]->score);
    }

    public function testQueryBuilder(): void
    {
        $results = self::index()->query(static function (Query $q): void {
            $q->term('plant', ['fields' => ['title'], 'boost' => 10]);
            $q->term('seed', ['presence' => 'required', 'wildcard' => Query::WILDCARD_TRAILING]);
        });
        $this->assertSame(['2'], self::refs($results));

        $fuzzy = self::index()->query(static fn (Query $q) => $q->term('wter', ['editDistance' => 1]));
        $this->assertSame(['1'], self::refs($fuzzy));

        $noStem = self::index()->query(static fn (Query $q) => $q->term('plants', ['usePipeline' => false]));
        $this->assertSame([], $noStem);
    }

    public function testParseErrorsCarryPositions(): void
    {
        try {
            self::index()->search('author:smith');
            $this->fail('expected a parse error');
        } catch (QueryParseException $e) {
            $this->assertSame("unrecognised field 'author', possible fields: 'title', 'body'", $e->getMessage());
            $this->assertSame(0, $e->start);
            $this->assertSame(6, $e->end);
        }
        try {
            self::index()->search('plant~x');
            $this->fail('expected a parse error');
        } catch (QueryParseException $e) {
            $this->assertSame('edit distance must be numeric', $e->getMessage());
        }
    }

    public function testPositionsAreKeptWhenWhitelisted(): void
    {
        $index = Lunr::build(static function (Builder $b): void {
            $b->field('body');
            $b->metadataWhitelist = ['position'];
            $b->add(['id' => 'a', 'body' => '😀 garden plants']);
        });
        $result = $index->search('plant')[0];
        $this->assertSame(['plant' => ['body' => ['position' => [[10, 6]]]]], $result->matchData->toArray());
        $this->assertSame(
            ['ref' => 'a', 'score' => $result->score, 'matchData' => ['metadata' => ['plant' => ['body' => ['position' => [[10, 6]]]]]]],
            $result->toArray()
        );
        $this->assertSame(
            '{"ref":"a","score":0.288,"matchData":{"metadata":{"plant":{"body":{"position":[[10,6]]}}}}}',
            json_encode($result)
        );
    }

    public function testSaveAndLoad(): void
    {
        $index = self::index();
        $json = $index->toJson();
        $this->assertSame('{"version":"2.3.9","fields":["title","body"],', substr($json, 0, 45));
        $loaded = Index::load($json);
        $this->assertSame($json, $loaded->toJson());
        $this->assertSame(self::refs($index->search('plant')), self::refs($loaded->search('plant')));
        $this->assertSame($json, Index::load($index->toArray())->toJson());
    }

    public function testEmptyObjectsStayObjectsInJson(): void
    {
        $json = self::index()->toJson();
        $this->assertSame(1, preg_match('/\["befor",\{"_index":10,"title":\{\},"body":\{"2":\{\}\}\}\]/', $json));
    }

    public function testNumericFieldNamesAndRefsKeepJavaScriptKeyOrder(): void
    {
        $index = Lunr::build(static function (Builder $b): void {
            $b->field('name');
            $b->field('10');
            $b->field('2');
            $b->add(['id' => 'b', 'name' => 'x', '10' => 'x', '2' => 'x']);
            $b->add(['id' => 10, 'name' => 'x']);
            $b->add(['id' => 3, 'name' => 'x']);
        });
        $this->assertSame(['2', '10', 'name'], $index->fields);
        $this->assertStringContainsString('["x",{"2":{"b":{}},"10":{"b":{}},"_index":0,"name":{"3":{},"10":{},"b":{}}}]', $index->toJson());
    }

    public function testDocumentsCanBeObjects(): void
    {
        $doc = new class () {
            public string $id = 'obj';
            public string $title = 'Fishing trip';

            public function body(): string
            {
                return 'River fishing';
            }
        };
        $index = Lunr::build(static function (Builder $b) use ($doc): void {
            $b->field('title');
            $b->field('body');
            $b->field('summary', ['extractor' => static fn ($d) => strtoupper($d->title)]);
            $b->add($doc);
        });
        $this->assertSame(['obj'], self::refs($index->search('river')));
        $this->assertSame(['obj'], self::refs($index->search('summary:trip')));
    }

    public function testDocumentBoostAndBuilderSettings(): void
    {
        $index = Lunr::build(static function (Builder $b): void {
            $b->field('body');
            $b->b(0)->k1(2);
            $b->add(['id' => 'a', 'body' => 'green tea']);
            $b->add(['id' => 'b', 'body' => 'green tea'], ['boost' => 3]);
        });
        $this->assertSame(['b', 'a'], self::refs($index->search('green')));
    }

    public function testCustomPipelineFunctionAndPlugin(): void
    {
        $fold = Pipeline::registerFunction(
            static fn (Token $t) => $t->update(static fn (string $s) => strtr($s, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u'])),
            'testFold'
        );
        $plugin = static function (Builder $b) use ($fold): void {
            $b->pipeline->before(Lunr::stemmer(), $fold);
            $b->searchPipeline->before(Lunr::stemmer(), $fold);
        };
        $index = Lunr::build(static function (Builder $b) use ($plugin): void {
            $b->use($plugin);
            $b->field('body');
            $b->add(['id' => 1, 'body' => 'Müller Straße']);
        });
        $this->assertSame(['1'], self::refs($index->search('muller')));
        $this->assertSame(['testFold', 'stemmer'], $index->pipeline->toArray());
        $this->assertSame(['1'], self::refs(Index::load($index->toJson())->search('müller')));
    }

    public function testLoadingAnUnregisteredFunctionFails(): void
    {
        $this->expectException(LunrException::class);
        Index::load('{"version":"2.3.9","fields":[],"fieldVectors":[],"invertedIndex":[],"pipeline":["nope"]}');
    }

    public function testFieldNamesCannotContainSlash(): void
    {
        $this->expectException(\RangeException::class);
        (new Builder())->field('a/b');
    }

    public function testTokenizer(): void
    {
        $tokens = Tokenizer::tokenize("Hello-World  foo\u{00A0}BAR");
        $this->assertSame(['hello', 'world', 'foo', 'bar'], array_map('strval', $tokens));
        $this->assertSame([6, 5], $tokens[1]->metadata['position']);
        $this->assertSame(['1', 'two'], array_map('strval', Tokenizer::tokenize([1, 'Two'])));
        $this->assertSame([], Tokenizer::tokenize(null));
    }

    public function testPorterStemmerMatchesLunr(): void
    {
        $cases = [
            'consign' => 'consign', 'consigned' => 'consign', 'consigning' => 'consign', 'consignment' => 'consign',
            'knack' => 'knack', 'knightly' => 'knightli', 'yelling' => 'yell', 'relational' => 'relat',
            'happiness' => 'happi', 'caresses' => 'caress', 'ponies' => 'poni', 'y😀ying' => 'y😀i',
        ];
        foreach ($cases as $word => $stem) {
            $this->assertSame($stem, PorterStemmer::stem($word), $word);
        }
    }

    public function testJavaScriptNumberAndStringHelpers(): void
    {
        $this->assertSame('1e+21', Util::numberString(1e21));
        $this->assertSame('2.5e-7', Util::numberString(2.5e-7));
        $this->assertSame('0.000001', Util::numberString(1e-6));
        $this->assertSame('1', Util::numberString(1.0));
        $this->assertSame('1,,x', Util::asString([1, null, 'x']));
        $this->assertSame('ὀδυσσεύς', Util::lowercase('ὈΔΥΣΣΕΎΣ'));
        $this->assertSame(2, Util::jsLength('😀'));
        $this->assertSame(['10', '2', 'a', '😀', 'ｚ'], Util::jsSort(['ｚ', '😀', 'a', '2', '10']));
    }
}
