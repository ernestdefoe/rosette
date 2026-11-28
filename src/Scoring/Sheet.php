<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Scoring;

/**
 * How one contest is scored: its criteria and weights, and the rules the organiser picked.
 * A plain value, so the Scorer can be tested without a database.
 */
final class Sheet
{
    /**
     * @param array<int, int> $weights criterion id => weight in percent (they add up to 100)
     */
    public function __construct(
        public readonly array $weights,
        public readonly int $scale,
        public readonly string $format,
        public readonly string $style,
        public readonly int $judgeWeight,
        public readonly bool $normalize,
        public readonly int $minRatings,
        public readonly bool $trim,
    ) {
    }

    public function usesJudges(): bool
    {
        return $this->format !== 'community';
    }

    public function usesCommunity(): bool
    {
        return $this->format !== 'judges';
    }

    public function usesVotes(): bool
    {
        return $this->usesCommunity() && $this->style === 'votes';
    }

    /** A value on the contest's scale (1 to 5, or 1 to 10) as 0 to 100. */
    public function percent(int $value): float
    {
        $value = max(1, min($this->scale, $value));

        return ($value - 1) / max(1, $this->scale - 1) * 100;
    }
}
