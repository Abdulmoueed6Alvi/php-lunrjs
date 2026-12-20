<?php

declare(strict_types=1);

namespace Lunrjs;

/** One search result: the document's ref, its score and what matched. */
final class Result implements \JsonSerializable
{
    public function __construct(
        public readonly string $ref,
        public float|int $score,
        public readonly MatchData $matchData,
    ) {
    }

    /**
     * The result as lunr.js returns it: ["ref", "score", "matchData" => ["metadata" => ...]].
     *
     * @return array{ref: string, score: float|int, matchData: array{metadata: array<string, mixed>}}
     */
    public function toArray(): array
    {
        return ['ref' => $this->ref, 'score' => $this->score, 'matchData' => ['metadata' => $this->matchData->toArray()]];
    }

    /** @return array{ref: string, score: float|int, matchData: MatchData} */
    public function jsonSerialize(): array
    {
        return ['ref' => $this->ref, 'score' => $this->score, 'matchData' => $this->matchData];
    }
}
