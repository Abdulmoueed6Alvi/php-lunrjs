<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * Splits a query string into lexemes, like lunr.QueryLexer.
 *
 * @internal
 */
final class QueryLexer
{
    public const EOS = 'EOS';
    public const FIELD = 'FIELD';
    public const TERM = 'TERM';
    public const EDIT_DISTANCE = 'EDIT_DISTANCE';
    public const BOOST = 'BOOST';
    public const PRESENCE = 'PRESENCE';

    /** @var list<array{type: string, str: string, start: int, end: int}> */
    public array $lexemes = [];

    /** @var list<string> one JavaScript code unit per element */
    private array $str;

    private int $length;

    private int $pos = 0;

    private int $start = 0;

    /** @var list<int> */
    private array $escapeCharPositions = [];

    private string $separatorPattern;

    public function __construct(string $str)
    {
        $this->str = $str === '' ? [] : mb_str_split(Util::toUnits($str), 1, 'UTF-8');
        $this->length = count($this->str);
        $this->separatorPattern = '/\A' . Tokenizer::$separator . '\z/u';
    }

    public function run(): self
    {
        $state = 'lexText';
        while ($state !== null) {
            $state = $this->{$state}();
        }

        return $this;
    }

    private function sliceString(): string
    {
        $subSlices = [];
        $sliceStart = $this->start;
        foreach ($this->escapeCharPositions as $sliceEnd) {
            $subSlices[] = implode('', array_slice($this->str, $sliceStart, max(0, $sliceEnd - $sliceStart)));
            $sliceStart = $sliceEnd + 1;
        }
        $subSlices[] = implode('', array_slice($this->str, $sliceStart, max(0, $this->pos - $sliceStart)));
        $this->escapeCharPositions = [];

        return Util::fromUnits(implode('', $subSlices));
    }

    private function emit(string $type): void
    {
        $this->lexemes[] = ['type' => $type, 'str' => $this->sliceString(), 'start' => $this->start, 'end' => $this->pos];
        $this->start = $this->pos;
    }

    private function escapeCharacter(): void
    {
        $this->escapeCharPositions[] = $this->pos - 1;
        $this->pos += 1;
    }

    private function next(): string
    {
        if ($this->pos >= $this->length) {
            return self::EOS;
        }

        return $this->str[$this->pos++];
    }

    private function width(): int
    {
        return $this->pos - $this->start;
    }

    private function ignore(): void
    {
        if ($this->start === $this->pos) {
            $this->pos += 1;
        }
        $this->start = $this->pos;
    }

    private function backup(): void
    {
        $this->pos -= 1;
    }

    private function acceptDigitRun(): void
    {
        do {
            $char = $this->next();
            $code = $char === self::EOS ? 0 : mb_ord($char, 'UTF-8');
        } while ($char !== self::EOS && $code > 47 && $code < 58);
        if ($char !== self::EOS) {
            $this->backup();
        }
    }

    private function more(): bool
    {
        return $this->pos < $this->length;
    }

    private function lexField(): string
    {
        $this->backup();
        $this->emit(self::FIELD);
        $this->ignore();

        return 'lexText';
    }

    private function lexTerm(): ?string
    {
        if ($this->width() > 1) {
            $this->backup();
            $this->emit(self::TERM);
        }
        $this->ignore();

        return $this->more() ? 'lexText' : null;
    }

    private function lexEditDistance(): string
    {
        $this->ignore();
        $this->acceptDigitRun();
        $this->emit(self::EDIT_DISTANCE);

        return 'lexText';
    }

    private function lexBoost(): string
    {
        $this->ignore();
        $this->acceptDigitRun();
        $this->emit(self::BOOST);

        return 'lexText';
    }

    private function lexEos(): ?string
    {
        if ($this->width() > 0) {
            $this->emit(self::TERM);
        }

        return null;
    }

    private function lexText(): ?string
    {
        while (true) {
            $char = $this->next();
            if ($char === self::EOS) {
                return 'lexEos';
            }
            if ($char === '\\') {
                $this->escapeCharacter();
                continue;
            }
            if ($char === ':') {
                return 'lexField';
            }
            if ($char === '~') {
                $this->backup();
                if ($this->width() > 0) {
                    $this->emit(self::TERM);
                }

                return 'lexEditDistance';
            }
            if ($char === '^') {
                $this->backup();
                if ($this->width() > 0) {
                    $this->emit(self::TERM);
                }

                return 'lexBoost';
            }
            if (($char === '+' || $char === '-') && $this->width() === 1) {
                $this->emit(self::PRESENCE);

                return 'lexText';
            }
            if (preg_match($this->separatorPattern, $char) === 1) {
                return 'lexTerm';
            }
        }
    }
}
