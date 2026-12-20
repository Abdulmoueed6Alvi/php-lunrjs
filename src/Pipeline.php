<?php

declare(strict_types=1);

namespace Lunrjs;

/**
 * An ordered list of functions that each token runs through, like
 * lunr.Pipeline. A function is called as fn(Token $token, int $index,
 * array $tokens) and returns a Token, a list of Tokens, or null (or "") to
 * drop the token.
 *
 * Functions must be registered with a label to be saved in an index.
 */
final class Pipeline
{
    /** @var array<string, \Closure> */
    private static array $registered = [];

    /** @var \WeakMap<\Closure, string>|null */
    private static ?\WeakMap $labels = null;

    /** Called with a warning message; null sends warnings to trigger_error(E_USER_WARNING). */
    public static ?\Closure $warn = null;

    /** @var list<\Closure> */
    private array $stack = [];

    /**
     * Registers a function under a label, so that an index that uses it can be
     * saved and loaded (lunr.js needs a function with the same label).
     * Returns the function as a Closure: add that Closure to pipelines.
     */
    public static function registerFunction(callable $fn, string $label): \Closure
    {
        $fn = $fn instanceof \Closure ? $fn : \Closure::fromCallable($fn);
        if (isset(self::$registered[$label])) {
            self::warn("Overwriting existing registered function: {$label}");
        }
        self::labels()[$fn] = $label;
        self::$registered[$label] = $fn;

        return $fn;
    }

    /** The function registered under a label, or null. */
    public static function registeredFunction(string $label): ?\Closure
    {
        Lunr::registerDefaults();
        return self::$registered[$label] ?? null;
    }

    /** The label a function was registered with, or null. */
    public static function labelOf(\Closure $fn): ?string
    {
        return self::labels()[$fn] ?? null;
    }

    /** @param list<string> $serialised */
    public static function load(array $serialised): self
    {
        Lunr::registerDefaults();
        $pipeline = new self();
        foreach ($serialised as $name) {
            $fn = self::$registered[$name] ?? null;
            if ($fn === null) {
                throw new LunrException("Cannot load unregistered function: {$name}");
            }
            $pipeline->stack[] = $fn;
        }

        return $pipeline;
    }

    /** @internal */
    public static function warn(string $message): void
    {
        if (self::$warn !== null) {
            (self::$warn)($message);
        } else {
            trigger_error($message, E_USER_WARNING);
        }
    }

    /** @return \WeakMap<\Closure, string> */
    private static function labels(): \WeakMap
    {
        return self::$labels ??= new \WeakMap();
    }

    private static function warnIfFunctionNotRegistered(\Closure $fn): void
    {
        $label = self::labelOf($fn);
        if ($label === null || !isset(self::$registered[$label])) {
            self::warn('Function is not registered with pipeline. This may cause problems when serialising the index.');
        }
    }

    private static function closure(callable $fn): \Closure
    {
        return $fn instanceof \Closure ? $fn : \Closure::fromCallable($fn);
    }

    /** Adds functions to the end of the pipeline. */
    public function add(callable ...$fns): self
    {
        foreach ($fns as $fn) {
            $fn = self::closure($fn);
            self::warnIfFunctionNotRegistered($fn);
            $this->stack[] = $fn;
        }

        return $this;
    }

    /** Adds a function right after an existing one. */
    public function after(\Closure $existingFn, callable $newFn): self
    {
        $newFn = self::closure($newFn);
        self::warnIfFunctionNotRegistered($newFn);
        $pos = $this->position($existingFn);
        array_splice($this->stack, $pos + 1, 0, [$newFn]);

        return $this;
    }

    /** Adds a function right before an existing one. */
    public function before(\Closure $existingFn, callable $newFn): self
    {
        $newFn = self::closure($newFn);
        self::warnIfFunctionNotRegistered($newFn);
        $pos = $this->position($existingFn);
        array_splice($this->stack, $pos, 0, [$newFn]);

        return $this;
    }

    /** Removes a function, if it is in the pipeline. */
    public function remove(\Closure $fn): void
    {
        $pos = array_search($fn, $this->stack, true);
        if ($pos !== false) {
            array_splice($this->stack, $pos, 1);
        }
    }

    /**
     * Runs tokens through every function in turn.
     *
     * @param list<Token> $tokens
     * @return list<Token>
     */
    public function run(array $tokens): array
    {
        foreach ($this->stack as $fn) {
            $memo = [];
            foreach ($tokens as $j => $token) {
                $result = $fn($token, $j, $tokens);
                if ($result === null || $result === '') {
                    continue;
                }
                if (is_array($result)) {
                    foreach ($result as $r) {
                        $memo[] = $r;
                    }
                } else {
                    $memo[] = $result;
                }
            }
            $tokens = $memo;
        }

        return $tokens;
    }

    /**
     * Runs one string through the pipeline and gives back the strings.
     *
     * @param array<string, mixed>|null $metadata
     * @return list<string>
     */
    public function runString(string $str, ?array $metadata = null): array
    {
        return array_map(static fn ($t) => (string) $t, $this->run([new Token($str, $metadata)]));
    }

    public function reset(): void
    {
        $this->stack = [];
    }

    /** @return list<\Closure> */
    public function functions(): array
    {
        return $this->stack;
    }

    /**
     * The labels of the functions, as saved in an index.
     *
     * @return list<string|null>
     */
    public function toArray(): array
    {
        $out = [];
        foreach ($this->stack as $fn) {
            self::warnIfFunctionNotRegistered($fn);
            $out[] = self::labelOf($fn);
        }

        return $out;
    }

    private function position(\Closure $fn): int
    {
        $pos = array_search($fn, $this->stack, true);
        if ($pos === false) {
            throw new LunrException('Cannot find existingFn');
        }

        return $pos;
    }
}
