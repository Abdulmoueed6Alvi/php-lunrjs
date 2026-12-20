<?php

// Builds a lunr.js search index for a folder of Markdown files, with no
// Node.js. Writes search-index.json (the index) and search-docs.json (titles
// and URLs to show with the results), which examples/search.html loads.
//
//   php examples/build-index.php path/to/posts out_dir

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Lunrjs\Builder;
use Lunrjs\Lunr;

$source = $argv[1] ?? __DIR__ . '/posts';
$outDir = $argv[2] ?? __DIR__;

$docs = [];
$paths = glob($source . '/*.md') ?: [];
sort($paths);
foreach ($paths as $path) {
    $text = (string) file_get_contents($path);
    $slug = basename($path, '.md');
    $title = preg_match('/^#\s+(.+)$/m', $text, $m) ? trim($m[1]) : $slug;
    $docs[] = ['id' => $slug, 'url' => "/{$slug}/", 'title' => $title, 'body' => preg_replace('/[#*_`>\[\]()]/', ' ', $text)];
}

$index = Lunr::build(static function (Builder $b) use ($docs): void {
    $b->ref('id');
    $b->field('title', ['boost' => 10]);
    $b->field('body');
    $b->metadataWhitelist = ['position'];
    foreach ($docs as $doc) {
        $b->add($doc);
    }
});

file_put_contents("{$outDir}/search-index.json", $index->toJson());
$meta = [];
foreach ($docs as $doc) {
    $meta[$doc['id']] = ['title' => $doc['title'], 'url' => $doc['url']];
}
file_put_contents("{$outDir}/search-docs.json", json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
echo 'Indexed ' . count($docs) . " documents into {$outDir}/search-index.json\n";
