<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A set of document refs used while running a query, like lunr.Set, with
 * the special sets complete() (everything) and emptySet().
 *
 * @internal
 */
class DocSet
{
    /** @var array<string, true> keys are "\0" . ref so numeric refs stay strings */
    private array $elements = [];

    private static ?DocSet $complete = null;

    private static ?DocSet $empty = null;

    /** @param iterable<string> $elements */
    public function __construct(iterable $elements = [])
    {
        foreach ($elements as $e) {
            $this->elements["\0" . $e] = true;
        }
    }

    public static function complete(): self
    {
        return self::$complete ??= new class () extends DocSet {
            public function intersect(DocSet $other): DocSet
            {
                return $other;
            }

            public function union(DocSet $other): DocSet
            {
                return $this;
            }

            public function contains(string $object): bool
            {
                return true;
            }
        };
    }

    public static function emptySet(): self
    {
        return self::$empty ??= new class () extends DocSet {
            public function intersect(DocSet $other): DocSet
            {
                return $this;
            }

            public function union(DocSet $other): DocSet
            {
                return $other;
            }

            public function contains(string $object): bool
            {
                return false;
            }
        };
    }

    public function length(): int
    {
        return count($this->elements);
    }

    public function contains(string $object): bool
    {
        return isset($this->elements["\0" . $object]);
    }

    public function intersect(DocSet $other): DocSet
    {
        if ($other === self::complete()) {
            return $this;
        }
        if ($other === self::emptySet()) {
            return $other;
        }
        [$a, $b] = $this->length() < $other->length() ? [$this, $other] : [$other, $this];
        $set = new DocSet();
        foreach ($a->elements as $k => $_) {
            if (isset($b->elements[$k])) {
                $set->elements[$k] = true;
            }
        }

        return $set;
    }

    public function union(DocSet $other): DocSet
    {
        if ($other === self::complete()) {
            return $other;
        }
        if ($other === self::emptySet()) {
            return $this;
        }
        $set = new DocSet();
        $set->elements = $this->elements + $other->elements;

        return $set;
    }
}
