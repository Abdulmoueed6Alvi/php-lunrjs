<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Helpers that make PHP behave like the JavaScript lunr.js runs on: UTF-16
 * strings, object key order and number formatting.
 *
 * @internal
 */
final class Util
{
    /** Offset that maps a UTF-16 surrogate (0xD800-0xDFFF) to a stand-in in Unicode plane 16. */
    private const UNIT_BASE = 0x100000 - 0xD800;

    /**
     * True for a key JavaScript treats as an array index: such keys are listed
     * first, in numeric order, in Object.keys().
     */
    public static function isIntegerKey(string $key): bool
    {
        if ($key === '0') {
            return true;
        }
        if ($key === '' || strlen($key) > 10 || preg_match('/\A[1-9][0-9]*\z/', $key) !== 1) {
            return false;
        }

        return (int) $key <= 4294967294;
    }

    /**
     * The keys of an array in the order Object.keys() would list them, as
     * strings (PHP turns "12" into the integer 12).
     *
     * @param array<array-key, mixed> $array
     * @return list<string>
     */
    public static function jsKeys(array $array): array
    {
        $ints = [];
        $rest = [];
        foreach ($array as $key => $_) {
            $key = (string) $key;
            if (self::isIntegerKey($key)) {
                $ints[] = $key;
            } else {
                $rest[] = $key;
            }
        }
        if ($ints === []) {
            return $rest;
        }
        usort($ints, static fn (string $a, string $b): int => (int) $a <=> (int) $b);

        return array_merge($ints, $rest);
    }

    /**
     * Sorts strings by UTF-16 code units, like Array.prototype.sort in JavaScript.
     *
     * @param list<string> $strings
     * @return list<string>
     */
    public static function jsSort(array $strings): array
    {
        $plain = true;
        foreach ($strings as $s) {
            if (preg_match('/[\x{E000}-\x{FFFF}]/u', $s) === 1) {
                $plain = false;
                break;
            }
        }
        if ($plain) {
            // Without U+E000..U+FFFF, UTF-8 byte order is UTF-16 code unit order.
            sort($strings, SORT_STRING);

            return $strings;
        }
        usort($strings, static fn (string $a, string $b): int => self::compare($a, $b));

        return $strings;
    }

    /** Compares two strings by UTF-16 code units. */
    public static function compare(string $a, string $b): int
    {
        return strcmp(self::utf16Key($a), self::utf16Key($b)) <=> 0;
    }

    public static function jsLess(string $a, string $b): bool
    {
        if (preg_match('/[\x{E000}-\x{FFFF}]/u', $a . $b) !== 1) {
            return strcmp($a, $b) < 0;
        }

        return self::compare($a, $b) < 0;
    }

    private static function utf16Key(string $s): string
    {
        return mb_convert_encoding($s, 'UTF-16BE', 'UTF-8');
    }

    /**
     * lunr.js walks strings one UTF-16 code unit at a time. Characters outside
     * the Basic Multilingual Plane are written as two stand-in characters (one
     * per code unit) from Unicode plane 16, so that one PHP character is one
     * JavaScript code unit. fromUnits() turns them back.
     */
    public static function toUnits(string $str): string
    {
        if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $str) !== 1) {
            return $str;
        }

        return (string) preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', static function (array $m): string {
            $o = mb_ord($m[0], 'UTF-8') - 0x10000;

            return mb_chr(self::UNIT_BASE + 0xD800 + ($o >> 10), 'UTF-8')
                . mb_chr(self::UNIT_BASE + 0xDC00 + ($o & 0x3FF), 'UTF-8');
        }, $str);
    }

    public static function fromUnits(string $str): string
    {
        if (preg_match('/[\x{100000}-\x{1007FF}]/u', $str) !== 1) {
            return $str;
        }
        $base = self::UNIT_BASE;

        return (string) preg_replace_callback(
            '/[\x{100000}-\x{1003FF}][\x{100400}-\x{1007FF}]|[\x{100000}-\x{1007FF}]/u',
            static function (array $m) use ($base): string {
                $chars = mb_str_split($m[0], 1, 'UTF-8');
                if (count($chars) === 2) {
                    $hi = mb_ord($chars[0], 'UTF-8') - $base;
                    $lo = mb_ord($chars[1], 'UTF-8') - $base;

                    return mb_chr(0x10000 + (($hi - 0xD800) << 10) + ($lo - 0xDC00), 'UTF-8');
                }

                return "\u{FFFD}"; // a lone half of a pair cannot be stored in UTF-8
            },
            $str
        );
    }

    /** String#length in JavaScript (UTF-16 code units). */
    public static function jsLength(string $str): int
    {
        if (!preg_match('/[^\x00-\x7F]/', $str)) {
            return strlen($str);
        }

        return mb_strlen($str, 'UTF-8') + (int) preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $str);
    }

    /** JavaScript's String#toLowerCase, including the final-sigma rule. */
    public static function lowercase(string $text): string
    {
        if (!preg_match('/[^\x00-\x7F]/', $text)) {
            return strtolower($text);
        }
        if (!str_contains($text, 'Σ')) {
            return mb_strtolower($text, 'UTF-8');
        }
        $chars = mb_str_split($text, 1, 'UTF-8');
        $out = '';
        foreach ($chars as $i => $c) {
            if ($c === 'Σ') {
                $out .= self::isFinalSigma($chars, $i) ? 'ς' : 'σ';
            } else {
                $out .= mb_strtolower($c, 'UTF-8');
            }
        }

        return $out;
    }

    /** @param list<string> $chars */
    private static function isFinalSigma(array $chars, int $index): bool
    {
        $cased = '/\A[\p{Ll}\p{Lu}\p{Lt}]\z/u';
        $ignorable = "/\\A[\\p{Mn}\\p{Me}\\p{Cf}\\p{Lm}\\p{Sk}'.:\\x{00B7}\\x{2018}\\x{2019}\\x{2024}\\x{FE52}\\x{FF07}\\x{FF0E}]\\z/u";
        $before = $index - 1;
        while ($before >= 0 && preg_match($ignorable, $chars[$before]) === 1) {
            $before--;
        }
        if ($before < 0 || preg_match($cased, $chars[$before]) !== 1) {
            return false;
        }
        $after = $index + 1;
        $n = count($chars);
        while ($after < $n && preg_match($ignorable, $chars[$after]) === 1) {
            $after++;
        }

        return !($after < $n && preg_match($cased, $chars[$after]) === 1);
    }

    /** JavaScript's String(value), as lunr.utils.asString uses it (null gives ""). */
    public static function asString(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_string($value) => $value,
            $value === true => 'true',
            $value === false => 'false',
            is_int($value) => (string) $value,
            is_float($value) => self::numberString($value),
            is_array($value) => array_is_list($value)
                ? implode(',', array_map(static fn ($v) => $v === null ? '' : self::asString($v), $value))
                : '[object Object]',
            $value instanceof \Stringable => (string) $value,
            default => '[object Object]',
        };
    }

    /** Number::toString from the ECMAScript specification. */
    public static function numberString(int|float $value): string
    {
        if (is_int($value)) {
            if (abs($value) < 2 ** 53) {
                return (string) $value;
            }
            $value = (float) $value;
        }
        if (is_nan($value)) {
            return 'NaN';
        }
        if (is_infinite($value)) {
            return $value > 0 ? 'Infinity' : '-Infinity';
        }
        if ($value == 0.0) {
            return '0';
        }
        $sign = $value < 0 ? '-' : '';
        $repr = strtolower((string) json_encode(abs($value))); // shortest round-trip digits
        $parts = explode('e', $repr);
        $mantissa = $parts[0];
        $exp = isset($parts[1]) ? (int) $parts[1] : 0;
        $mp = explode('.', $mantissa);
        $intPart = $mp[0];
        $fracPart = $mp[1] ?? '';
        if ($fracPart === '0') {
            $fracPart = '';
        }
        $digits = $intPart . $fracPart;
        $point = strlen($intPart) + $exp;
        $lead = strlen($digits) - strlen(ltrim($digits, '0'));
        $digits = substr($digits, $lead);
        $point -= $lead;
        $digits = rtrim($digits, '0');
        $k = strlen($digits);
        $n = $point;
        if ($k <= $n && $n <= 21) {
            $body = $digits . str_repeat('0', $n - $k);
        } elseif ($n > 0 && $n <= 21) {
            $body = substr($digits, 0, $n) . '.' . substr($digits, $n);
        } elseif ($n > -6 && $n <= 0) {
            $body = '0.' . str_repeat('0', -$n) . $digits;
        } else {
            $e = $n - 1;
            $eStr = $e < 0 ? '-' . (-$e) : '+' . $e;
            $body = $k === 1 ? "{$digits}e{$eStr}" : $digits[0] . '.' . substr($digits, 1) . "e{$eStr}";
        }

        return $sign . $body;
    }

    /** Math.round from JavaScript (halves go up). */
    public static function jsRound(float $value): float
    {
        $floor = floor($value);

        return $value - $floor >= 0.5 ? $floor + 1 : $floor;
    }

    /**
     * Reads a field from a document: an array (string keys), an ArrayAccess
     * object or an object's public property or getter method. Gives
     * Util::missing() when the document has no such field.
     */
    public static function fetch(mixed $doc, string $name): mixed
    {
        if (is_array($doc)) {
            return array_key_exists($name, $doc) ? $doc[$name] : self::missing();
        }
        if ($doc instanceof \ArrayAccess) {
            return $doc->offsetExists($name) ? $doc[$name] : self::missing();
        }
        if (is_object($doc)) {
            if (isset($doc->{$name}) || property_exists($doc, $name)) {
                return $doc->{$name};
            }
            if (is_callable([$doc, $name])) {
                return $doc->{$name}();
            }
        }

        return self::missing();
    }

    /** Stands for JavaScript's undefined (a field the document does not have). */
    public static function missing(): Missing
    {
        static $missing = null;

        return $missing ??= new Missing();
    }
}
