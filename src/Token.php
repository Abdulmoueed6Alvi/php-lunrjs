<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * A piece of text with metadata (such as its position), as it moves through
 * the tokenizer and the pipeline, like lunr.Token.
 */
final class Token implements \Stringable
{
    public string $str;

    /** @var array<string, mixed> */
    public array $metadata;

    /** @param array<string, mixed>|null $metadata */
    public function __construct(string $str = '', ?array $metadata = null)
    {
        $this->str = $str;
        $this->metadata = $metadata ?? [];
    }

    public function __toString(): string
    {
        return $this->str;
    }

    /**
     * Replaces the text with the result of $fn(string $str, array $metadata);
     * returns the token.
     */
    public function update(callable $fn): self
    {
        $this->str = (string) $fn($this->str, $this->metadata);

        return $this;
    }

    /** A copy of the token, with the text passed through $fn when given. */
    public function clone(?callable $fn = null): self
    {
        return new self($fn === null ? $this->str : (string) $fn($this->str, $this->metadata), $this->metadata);
    }
}
