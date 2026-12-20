# lunrjs for PHP

[![CI](https://github.com/Abdulmoueed6Alvi/php-lunrjs/actions/workflows/ci.yml/badge.svg)](https://github.com/Abdulmoueed6Alvi/php-lunrjs/actions/workflows/ci.yml)

Build and search [lunr.js](https://lunrjs.com) indexes in pure PHP. No Node.js needed.

lunr.js is a common way to add search to a static site or a small app: the server builds an index
once, and the browser downloads it and searches it with no search server. PHP sites (Laravel,
WordPress, Jigsaw, Statamic, Kirby, plain PHP) have had to run lunr.js through Node.js in their
build to make that index. This library is a port of lunr.js 2.3.9. It writes the same index JSON,
byte for byte, so `lunr.Index.load` in the browser reads an index built in PHP. It can also search
the index in PHP, with the same results and scores as lunr.js.

## Install

```sh
composer require abdulmoueed6alvi/lunrjs
```

PHP 8.1 or newer with the mbstring extension. No other dependencies.

## Quick start

```php
use Lunrjs\Builder;
use Lunrjs\Lunr;

$docs = [
    ['id' => 1, 'title' => 'Watering plants', 'body' => 'Water garden plants early in the morning.'],
    ['id' => 2, 'title' => 'Starting seeds', 'body' => 'Plant seeds indoors six weeks before the last frost.'],
];

$index = Lunr::build(function (Builder $b) use ($docs) {
    $b->ref('id');
    $b->field('title', ['boost' => 10]);
    $b->field('body');
    foreach ($docs as $doc) {
        $b->add($doc);
    }
});

$results = $index->search('plant');
$results[0]->ref;                    // "1"
$results[0]->score;                  // 1.482
$index->search('water*')[0]->score;  // 2.024
```

`Lunr::build()` uses lunr's default pipeline: lower case, trimming, English stop words and the
Porter stemmer, so "planting" finds "plants".

## Use the index in the browser

Save the index from PHP:

```php
file_put_contents('public/search-index.json', $index->toJson()); // the same text as JSON.stringify(idx)
```

and load it with lunr.js 2.3.9 in the page:

```html
<script src="https://unpkg.com/lunr@2.3.9/lunr.min.js"></script>
<script>
  fetch("/search-index.json")
    .then((r) => r.json())
    .then((data) => {
      const index = lunr.Index.load(data);
      console.log(index.search("plant"));
    });
</script>
```

`examples/build-index.php` indexes a folder of Markdown files and `examples/search.html` is a small
search page for that index.

## Load an index made by lunr.js

```php
use Lunrjs\Index;

$index = Index::load(file_get_contents('search-index.json')); // a JSON string or the decoded array
$index->search('garden');
```

## Searching

`search()` takes lunr's query syntax and returns `Lunrjs\Result` objects, best first:

| Query | Meaning |
| --- | --- |
| `plant water` | either term |
| `+plant -water` | must have "plant", must not have "water" |
| `title:plant` | only in the title field |
| `pla*`, `*ing` | wildcards (no stemming) |
| `plnat~1` | up to one edit away |
| `plant^10 water` | "plant" counts ten times as much |
| `\:` | a literal special character |

```php
$result = $index->search('plant')[0];
$result->ref;                    // "1"
$result->score;                  // 1.482
$result->matchData->toArray();   // ['plant' => ['title' => [], 'body' => []]]
$result->toArray();              // the same shape lunr.js returns
json_encode($result);            // JSON as lunr.js would give it
```

A query that lunr.js cannot parse throws `Lunrjs\QueryParseException`, with the same message and
the same `start` and `end` positions.

To build a query in code, use `query()`:

```php
use Lunrjs\Query;

$index->query(function (Query $q) {
    $q->term('plant', ['fields' => ['title'], 'boost' => 10]);
    $q->term('water', ['presence' => 'required']);      // or Query::REQUIRED; also 'prohibited'
    $q->term('seed', ['wildcard' => 'trailing']);       // 'leading', 'trailing' or 'both'
    $q->term('frost', ['editDistance' => 1]);
    $q->term('indoors', ['usePipeline' => false]);      // skip stemming for this term
});
```

## Building options

```php
Lunr::build(function (Builder $b) use ($docs) {
    $b->ref('slug');                                     // the ref field (default "id"); refs come back as strings
    $b->field('title', ['boost' => 10]);
    $b->field('author', ['extractor' => fn ($doc) => $doc['author']['name']]);
    $b->metadataWhitelist = ['position'];                // keep match positions (UTF-16 offsets, as in lunr.js)
    $b->b(0.75);                                         // field length normalisation, 0 to 1
    $b->k1(1.2);                                         // term frequency saturation
    $b->add($doc, ['boost' => 2]);                       // document boost
});
```

Documents can be arrays, `ArrayAccess` objects, or objects with public properties or getter methods
named after the fields.

### Pipeline functions and plugins

A pipeline function takes a `Lunrjs\Token` and returns a token, a list of tokens, or `null` to drop
it. Register it with the label lunr.js uses for it, so the index can be loaded in the browser (where
a function with the same label must be registered too):

```php
use Lunrjs\Pipeline;
use Lunrjs\Token;

$fold = Pipeline::registerFunction(
    fn (Token $t) => $t->update(fn (string $s) => strtr($s, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u'])),
    'fold'
);

$plugin = function (Builder $b) use ($fold) {
    $b->pipeline->before(Lunr::stemmer(), $fold);
    $b->searchPipeline->before(Lunr::stemmer(), $fold);
};

Lunr::build(function (Builder $b) use ($plugin) {
    $b->use($plugin);
    // ...
});
```

`new Builder()` gives empty pipelines, like `new lunr.Builder()` in JavaScript. Warnings that
lunr.js prints (an unregistered pipeline function, a version mismatch when loading) go to
`trigger_error()`; set `Pipeline::$warn` to a closure to handle them yourself.

## Compatibility

The tests build hundreds of random indexes (with Unicode text, emoji, numbers, odd refs and field
names, boosts and the position whitelist) and run thousands of random queries, in this library and
in lunr.js 2.3.9 on Node.js. They check that:

- the index JSON is the same text,
- results come back in the same order with the same scores and match metadata, or with the same
  parse error,
- each side loads the other's index and gets the same results.

Before release, 1,600 random indexes with about 24,000 queries matched lunr.js this way.

To keep that promise, the library keeps lunr.js's behaviour, including the odd parts: an empty query
returns every document with a score of 0, a token made only of punctuation is indexed as an empty
term, refs and field names that look like numbers are ordered the way JavaScript orders object keys,
and positions count UTF-16 code units.

## Speed

About as fast as lunr.js on Node.js. With 5,000 documents of 60 words on PHP 8.3: building takes
0.85 s (lunr.js: 0.73 s), a fuzzy plus wildcard query 0.04 s (lunr.js: 0.03 s), and writing the
3.8 MB index JSON 0.5 s.

## Limits

- English only. The lunr-languages plugins (stemmers for other languages) are not ported.
- The whole index is held in memory, like lunr.js; this suits a site search, not millions of
  documents.

## Development

```sh
composer install
(cd tests/js && npm install)   # lunr.js 2.3.9 for the compatibility tests
vendor/bin/phpunit
```

Without Node.js the compatibility tests are skipped; set `LUNRJS_REQUIRE_JS=1` to make them fail
instead. `php tests/mini-phpunit.php` runs the same tests without PHPUnit.

## License

MIT. lunr.js is copyright Oliver Nightingale and released under the MIT license; see LICENSE.
