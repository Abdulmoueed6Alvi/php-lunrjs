<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * The Porter stemmer exactly as lunr.js 2.3.9 has it, so that a word stems
 * to the same term in PHP and in the browser.
 */
final class PorterStemmer
{
    private const STEP2 = [
        'ational' => 'ate', 'tional' => 'tion', 'enci' => 'ence', 'anci' => 'ance', 'izer' => 'ize', 'bli' => 'ble',
        'alli' => 'al', 'entli' => 'ent', 'eli' => 'e', 'ousli' => 'ous', 'ization' => 'ize', 'ation' => 'ate',
        'ator' => 'ate', 'alism' => 'al', 'iveness' => 'ive', 'fulness' => 'ful', 'ousness' => 'ous',
        'aliti' => 'al', 'iviti' => 'ive', 'biliti' => 'ble', 'logi' => 'log',
    ];

    private const STEP3 = [
        'icate' => 'ic', 'ative' => '', 'alize' => 'al', 'iciti' => 'ic', 'ical' => 'ic', 'ful' => '', 'ness' => '',
    ];

    /** JavaScript's "." (no line terminators). */
    private const DOT = '[^\n\r\x{2028}\x{2029}]';
    private const C = '[^aeiou]';
    private const V = '[aeiouy]';
    private const CS = '[^aeiou][^aeiouy]*';
    private const VS = '[aeiouy][aeiou]*';

    /** @var array<string, string> */
    private static array $re = [];

    /** @var array<string, string> */
    private static array $cache = [];

    private const CACHE_LIMIT = 100000;

    /** Stems a word, with a cache because the same words come up again and again. */
    public static function stem(string $word): string
    {
        if (isset(self::$cache[$word])) {
            return self::$cache[$word];
        }
        if (count(self::$cache) >= self::CACHE_LIMIT) {
            self::$cache = [];
        }

        return self::$cache[$word] = self::stemWord($word);
    }

    private static function re(): array
    {
        if (self::$re !== []) {
            return self::$re;
        }
        $d = self::DOT;
        $cs = self::CS;
        $vs = self::VS;
        $v = self::V;

        return self::$re = [
            'mgr0' => "/\\A({$cs})?{$vs}{$cs}/u",
            'meq1' => "/\\A({$cs})?{$vs}{$cs}({$vs})?\\z/u",
            'mgr1' => "/\\A({$cs})?{$vs}{$cs}{$vs}{$cs}/u",
            's_v' => "/\\A({$cs})?{$v}/u",
            '1a' => "/\\A({$d}+?)(ss|i)es\\z/u",
            '1a2' => "/\\A({$d}+?)([^s])s\\z/u",
            '1b' => "/\\A({$d}+?)eed\\z/u",
            '1b2' => "/\\A({$d}+?)(ed|ing)\\z/u",
            'lastchar' => "/{$d}\\z/u",
            'atblz' => '/(at|bl|iz)\z/u',
            'double' => '/([^aeiouylsz])\1\z/u',
            'cvc' => "/\\A{$cs}{$v}[^aeiouwxy]\\z/u",
            '1c' => "/\\A({$d}+?[^aeiou])y\\z/u",
            '2' => "/\\A({$d}+?)(ational|tional|enci|anci|izer|bli|alli|entli|eli|ousli|ization|ation|ator|alism|iveness|fulness|ousness|aliti|iviti|biliti|logi)\\z/u",
            '3' => "/\\A({$d}+?)(icate|ative|alize|iciti|ical|ful|ness)\\z/u",
            '4' => "/\\A({$d}+?)(al|ance|ence|er|ic|able|ible|ant|ement|ment|ent|ou|ism|ate|iti|ous|ive|ize)\\z/u",
            '4b' => "/\\A({$d}+?)(s|t)(ion)\\z/u",
            '5' => "/\\A({$d}+?)e\\z/u",
            'll' => '/ll\z/u',
        ];
    }

    private static function stemWord(string $word): string
    {
        $w = Util::toUnits($word); // one character per JavaScript code unit
        if (mb_strlen($w, 'UTF-8') < 3) {
            return $word;
        }
        $re = self::re();

        $firstch = mb_substr($w, 0, 1, 'UTF-8');
        if ($firstch === 'y') {
            $w = 'Y' . substr($w, 1);
        }

        if (preg_match($re['1a'], $w, $m) || preg_match($re['1a2'], $w, $m)) {
            $w = $m[1] . $m[2];
        }

        if (preg_match($re['1b'], $w, $m)) {
            if (preg_match($re['mgr0'], $m[1])) {
                $w = (string) preg_replace($re['lastchar'], '', $w);
            }
        } elseif (preg_match($re['1b2'], $w, $m)) {
            $stem = $m[1];
            if (preg_match($re['s_v'], $stem)) {
                $w = $stem;
                if (preg_match($re['atblz'], $w)) {
                    $w .= 'e';
                } elseif (preg_match($re['double'], $w)) {
                    $w = (string) preg_replace($re['lastchar'], '', $w);
                } elseif (preg_match($re['cvc'], $w)) {
                    $w .= 'e';
                }
            }
        }

        if (preg_match($re['1c'], $w, $m)) {
            $w = $m[1] . 'i';
        }

        if (preg_match($re['2'], $w, $m) && preg_match($re['mgr0'], $m[1])) {
            $w = $m[1] . self::STEP2[$m[2]];
        }

        if (preg_match($re['3'], $w, $m) && preg_match($re['mgr0'], $m[1])) {
            $w = $m[1] . self::STEP3[$m[2]];
        }

        if (preg_match($re['4'], $w, $m)) {
            if (preg_match($re['mgr1'], $m[1])) {
                $w = $m[1];
            }
        } elseif (preg_match($re['4b'], $w, $m)) {
            $stem = $m[1] . $m[2];
            if (preg_match($re['mgr1'], $stem)) {
                $w = $stem;
            }
        }

        if (preg_match($re['5'], $w, $m)) {
            $stem = $m[1];
            if (preg_match($re['mgr1'], $stem) || (preg_match($re['meq1'], $stem) && !preg_match($re['cvc'], $stem))) {
                $w = $stem;
            }
        }

        if (preg_match($re['ll'], $w) && preg_match($re['mgr1'], $w)) {
            $w = (string) preg_replace($re['lastchar'], '', $w);
        }

        if ($firstch === 'y') {
            $w = 'y' . substr($w, 1);
        }

        return Util::fromUnits($w);
    }
}
