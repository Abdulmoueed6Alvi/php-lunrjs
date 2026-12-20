<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A sparse vector stored as a flat list [index, value, index, value, ...]
 * sorted by index, like lunr.Vector.
 */
final class Vector implements \JsonSerializable
{
    private float|int $magnitudeCache = 0;

    /** @param list<int|float> $elements */
    public function __construct(private array $elements = [])
    {
    }

    /** @return list<int|float> */
    public function elements(): array
    {
        return $this->elements;
    }

    public function positionForIndex(int|float $index): int
    {
        if ($this->elements === []) {
            return 0;
        }
        $start = 0;
        $end = intdiv(count($this->elements), 2);
        $sliceLength = $end - $start;
        $pivotPoint = intdiv($sliceLength, 2);
        $pivotIndex = $this->elements[$pivotPoint * 2];

        while ($sliceLength > 1) {
            if ($pivotIndex < $index) {
                $start = $pivotPoint;
            }
            if ($pivotIndex > $index) {
                $end = $pivotPoint;
            }
            if ($pivotIndex == $index) {
                break;
            }
            $sliceLength = $end - $start;
            $pivotPoint = $start + intdiv($sliceLength, 2);
            $pivotIndex = $this->elements[$pivotPoint * 2];
        }

        if ($pivotIndex == $index || $pivotIndex > $index) {
            return $pivotPoint * 2;
        }

        return ($pivotPoint + 1) * 2;
    }

    public function insert(int $insertIdx, int|float $val): void
    {
        $this->upsert($insertIdx, $val, static function (): never {
            throw new LunrException('duplicate index');
        });
    }

    /** Inserts a value, or replaces an existing one with $fn($existing, $val). */
    public function upsert(int $insertIdx, int|float $val, callable $fn): void
    {
        $this->magnitudeCache = 0;
        $position = $this->positionForIndex($insertIdx);
        if (isset($this->elements[$position]) && $this->elements[$position] == $insertIdx) {
            $this->elements[$position + 1] = $fn($this->elements[$position + 1], $val);
        } else {
            array_splice($this->elements, $position, 0, [$insertIdx, $val]);
        }
    }

    public function magnitude(): float|int
    {
        if ($this->magnitudeCache != 0) {
            return $this->magnitudeCache;
        }
        $sum = 0;
        $n = count($this->elements);
        for ($i = 1; $i < $n; $i += 2) {
            $v = $this->elements[$i];
            $sum += $v * $v;
        }

        return $this->magnitudeCache = sqrt($sum);
    }

    public function dot(Vector $other): float|int
    {
        $product = 0;
        $a = $this->elements;
        $b = $other->elements;
        $aLen = count($a);
        $bLen = count($b);
        $i = 0;
        $j = 0;
        while ($i < $aLen && $j < $bLen) {
            $av = $a[$i];
            $bv = $b[$j];
            if ($av < $bv) {
                $i += 2;
            } elseif ($av > $bv) {
                $j += 2;
            } else {
                $product += $a[$i + 1] * $b[$j + 1];
                $i += 2;
                $j += 2;
            }
        }

        return $product;
    }

    public function similarity(Vector $other): float|int
    {
        $mag = $this->magnitude();
        if ($mag == 0) {
            return 0;
        }
        $result = $this->dot($other) / $mag;

        return is_float($result) && is_nan($result) ? 0 : $result;
    }

    /** @return list<int|float> the values, without their indexes */
    public function toArray(): array
    {
        $out = [];
        $n = count($this->elements);
        for ($i = 1; $i < $n; $i += 2) {
            $out[] = $this->elements[$i];
        }

        return $out;
    }

    /** @return list<int|float> */
    public function jsonSerialize(): array
    {
        return $this->elements;
    }
}
