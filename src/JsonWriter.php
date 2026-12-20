<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Writes JSON the way JavaScript's JSON.stringify does: object keys in
 * JavaScript order, numbers in JavaScript form (1 rather than 1.0) and no
 * escaping of "/" or non-ASCII characters.
 *
 * PHP cannot tell an empty object from an empty list, so callers say which
 * arrays are objects with JsonObject.
 *
 * @internal
 */
final class JsonWriter
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    public static function generate(mixed $value): string
    {
        $out = '';
        self::write($value, $out);

        return $out;
    }

    public static function string(string $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    public static function write(mixed $value, string &$out): void
    {
        if ($value instanceof JsWritable) {
            self::write($value->toJsValue(), $out);

            return;
        }
        if ($value instanceof \stdClass) {
            self::writeObject((array) $value, $out, 0);

            return;
        }
        if ($value instanceof JsonObject) {
            self::writeObject($value->data, $out, $value->depth);

            return;
        }
        if ($value instanceof \JsonSerializable) {
            self::write($value->jsonSerialize(), $out);

            return;
        }
        if (is_array($value)) {
            if (array_is_list($value)) {
                $out .= '[';
                foreach ($value as $i => $v) {
                    if ($i > 0) {
                        $out .= ',';
                    }
                    self::write($v instanceof Missing ? null : $v, $out);
                }
                $out .= ']';
            } else {
                self::writeObject($value, $out, 0);
            }

            return;
        }
        $out .= match (true) {
            is_string($value) => self::string($value),
            is_int($value) => (string) $value,
            is_float($value) => is_finite($value) ? Util::numberString($value) : 'null',
            $value === true => 'true',
            $value === false => 'false',
            $value === null, $value instanceof Missing => 'null',
            $value instanceof \Stringable => self::string((string) $value),
            default => '{}',
        };
    }

    /**
     * Writes an array as an object. $depth more levels below it are objects too.
     *
     * @param array<array-key, mixed> $value
     */
    private static function writeObject(array $value, string &$out, int $depth): void
    {
        $out .= '{';
        $first = true;
        foreach (Util::jsKeys($value) as $k) {
            $v = $value[$k];
            if ($v instanceof Missing) {
                continue; // JSON.stringify leaves out undefined properties
            }
            if (!$first) {
                $out .= ',';
            }
            $first = false;
            $out .= self::string($k) . ':';
            if ($depth > 0 && is_array($v)) {
                self::writeObject($v, $out, $depth - 1);
            } else {
                self::write($v, $out);
            }
        }
        $out .= '}';
    }
}
