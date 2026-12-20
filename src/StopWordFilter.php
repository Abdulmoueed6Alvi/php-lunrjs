<?php

declare(strict_types=1);

namespace Lunrjs;

/** Pipeline functions that drop common words, like lunr.stopWordFilter. */
final class StopWordFilter
{
    /** lunr.js's English stop words. */
    public const STOP_WORDS = [
        'a', 'able', 'about', 'across', 'after', 'all', 'almost', 'also', 'am', 'among', 'an', 'and', 'any', 'are',
        'as', 'at', 'be', 'because', 'been', 'but', 'by', 'can', 'cannot', 'could', 'dear', 'did', 'do', 'does',
        'either', 'else', 'ever', 'every', 'for', 'from', 'get', 'got', 'had', 'has', 'have', 'he', 'her', 'hers',
        'him', 'his', 'how', 'however', 'i', 'if', 'in', 'into', 'is', 'it', 'its', 'just', 'least', 'let', 'like',
        'likely', 'may', 'me', 'might', 'most', 'must', 'my', 'neither', 'no', 'nor', 'not', 'of', 'off', 'often',
        'on', 'only', 'or', 'other', 'our', 'own', 'rather', 'said', 'say', 'says', 'she', 'should', 'since', 'so',
        'some', 'than', 'that', 'the', 'their', 'them', 'then', 'there', 'these', 'they', 'this', 'tis', 'to',
        'too', 'twas', 'us', 'wants', 'was', 'we', 'were', 'what', 'when', 'where', 'which', 'while', 'who',
        'whom', 'why', 'will', 'with', 'would', 'yet', 'you', 'your',
    ];

    /**
     * A pipeline function that drops the given words (lunr.generateStopWordFilter).
     *
     * @param list<string> $stopWords
     */
    public static function generate(array $stopWords): \Closure
    {
        $words = [];
        foreach ($stopWords as $w) {
            $words["\0" . $w] = true; // prefixed so numeric words stay strings
        }

        return static function (?Token $token) use ($words): ?Token {
            if ($token !== null && !isset($words["\0" . $token->str])) {
                return $token;
            }

            return null;
        };
    }
}
