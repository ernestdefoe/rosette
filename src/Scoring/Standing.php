<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Scoring;

/**
 * One entry's result: its overall score (0 to 100), the judges' and the community's parts,
 * how many people rated or voted for it, its score on each criterion, and whether it is ranked.
 */
final class Standing
{
    public const FEW_RATINGS = 'few_ratings';

    public const NO_JUDGES = 'no_judges';

    /**
     * @param array<int, float> $criteria criterion id => 0 to 100
     */
    public function __construct(
        public readonly int $entryId,
        public readonly ?float $score,
        public readonly ?float $judge,
        public readonly ?float $community,
        public readonly int $raters,
        public readonly array $criteria,
        public readonly ?string $unranked,
    ) {
    }

    public function ranked(): bool
    {
        return $this->unranked === null && $this->score !== null;
    }
}
