<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Names one field of one document: "fieldName/docRef", like lunr.FieldRef.
 */
final class FieldRef implements \Stringable
{
    public const JOINER = '/';

    public function __construct(
        public readonly string $docRef,
        public readonly string $fieldName,
        private ?string $stringValue = null,
    ) {
    }

    public static function fromString(string $s): self
    {
        $n = strpos($s, self::JOINER);
        if ($n === false) {
            throw new LunrException('malformed field ref string');
        }

        return new self(substr($s, $n + 1), substr($s, 0, $n), $s);
    }

    public function __toString(): string
    {
        return $this->stringValue ??= $this->fieldName . self::JOINER . $this->docRef;
    }
}
