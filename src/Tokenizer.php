<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Splits text into lower-case tokens on whitespace and hyphens, like
 * lunr.tokenizer. Each token's metadata holds its position (start and length
 * in UTF-16 code units, as lunr.js counts them) and its index.
 */
final class Tokenizer
{
    /** JavaScript's /[\s\-]+/ (its \s includes Unicode spaces), as a PCRE character class. */
    public const DEFAULT_SEPARATOR = '[\t\n\x{0B}\f\r \x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}\-]';

    /**
     * The character class (PCRE syntax, without delimiters) that separates
     * tokens; also used by the query parser between terms.
     */
    public static string $separator = self::DEFAULT_SEPARATOR;

    /**
     * @param array<string, mixed>|null $metadata
     * @return list<Token>
     */
    public static function tokenize(mixed $obj, ?array $metadata = null): array
    {
        if ($obj === null || $obj instanceof Missing) {
            return [];
        }
        if (is_array($obj) && array_is_list($obj)) {
            return array_map(
                static fn ($t) => new Token(Util::lowercase(Util::asString($t instanceof Missing ? null : $t)), self::cloneMetadata($metadata)),
                $obj
            );
        }
        $str = Util::lowercase(Util::asString($obj));
        $tokens = [];
        if ($str === '') {
            return $tokens;
        }
        $pattern = '/(?:(?!' . self::$separator . ').)+/su';
        if (preg_match_all($pattern, $str, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new \InvalidArgumentException('text is not valid UTF-8');
        }
        $ascii = !preg_match('/[^\x00-\x7F]/', $str);
        foreach ($matches[0] as [$piece, $byteStart]) {
            if ($ascii) {
                $start = $byteStart;
                $length = strlen($piece);
            } else {
                $start = Util::jsLength(substr($str, 0, $byteStart));
                $length = Util::jsLength($piece);
            }
            $meta = self::cloneMetadata($metadata) ?? [];
            $meta['position'] = [$start, $length];
            $meta['index'] = count($tokens);
            $tokens[] = new Token($piece, $meta);
        }

        return $tokens;
    }

    /**
     * lunr.utils.clone: a shallow copy that refuses nested objects.
     *
     * @param array<string, mixed>|null $metadata
     * @return array<string, mixed>|null
     */
    public static function cloneMetadata(?array $metadata): ?array
    {
        if ($metadata === null) {
            return null;
        }
        foreach ($metadata as $v) {
            if (is_array($v) && !array_is_list($v)) {
                throw new \TypeError('clone is not deep and does not support nested objects');
            }
        }

        return $metadata;
    }
}
