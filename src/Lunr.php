<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Builds lunr.js indexes in PHP. Lunr::build() is lunr(function () { ... }):
 *
 *     $index = Lunr::build(function (Builder $b) use ($docs) {
 *         $b->ref('id');
 *         $b->field('title', ['boost' => 10]);
 *         $b->field('body');
 *         foreach ($docs as $doc) {
 *             $b->add($doc);
 *         }
 *     });
 *     file_put_contents('search-index.json', $index->toJson());
 */
final class Lunr
{
    /** The lunr.js version whose index format and behaviour this library follows. */
    public const VERSION = '2.3.9';

    private static ?\Closure $trimmer = null;

    private static ?\Closure $stopWordFilter = null;

    private static ?\Closure $stemmer = null;

    /**
     * Builds an index with lunr.js's default pipelines: trimmer, stop word
     * filter and stemmer for indexing, stemmer for searching.
     *
     * @param callable(Builder): void $config
     */
    public static function build(callable $config): Index
    {
        $builder = new Builder();
        $builder->pipeline->add(self::trimmer(), self::stopWordFilter(), self::stemmer());
        $builder->searchPipeline->add(self::stemmer());
        $config($builder);

        return $builder->build();
    }

    /** lunr.trimmer, registered as "trimmer". */
    public static function trimmer(): \Closure
    {
        self::registerDefaults();

        return self::$trimmer;
    }

    /** lunr.stopWordFilter, registered as "stopWordFilter". */
    public static function stopWordFilter(): \Closure
    {
        self::registerDefaults();

        return self::$stopWordFilter;
    }

    /** lunr.stemmer (Porter), registered as "stemmer". */
    public static function stemmer(): \Closure
    {
        self::registerDefaults();

        return self::$stemmer;
    }

    /** @internal */
    public static function registerDefaults(): void
    {
        if (self::$trimmer !== null) {
            return;
        }
        self::$trimmer = Pipeline::registerFunction(static fn (Token $t): Token => Trimmer::trim($t), 'trimmer');
        self::$stopWordFilter = Pipeline::registerFunction(StopWordFilter::generate(StopWordFilter::STOP_WORDS), 'stopWordFilter');
        self::$stemmer = Pipeline::registerFunction(
            static fn (Token $t): Token => $t->update(static fn (string $s): string => PorterStemmer::stem($s)),
            'stemmer'
        );
    }

    /**
     * The inverse document frequency lunr.js uses for a term's posting.
     *
     * @param array<array-key, mixed> $posting
     */
    public static function idf(array $posting, int $documentCount): float
    {
        $documentsWithTerm = 0;
        foreach ($posting as $fieldName => $docs) {
            if ((string) $fieldName === '_index') {
                continue;
            }
            $documentsWithTerm += count($docs);
        }
        $x = ($documentCount - $documentsWithTerm + 0.5) / ($documentsWithTerm + 0.5);

        return log(1 + abs($x));
    }
}
