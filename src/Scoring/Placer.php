<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Scoring;

/**
 * Places and category awards from standings. Pure, like the Scorer.
 *
 * Order: score, then the judges' part, then how many people rated it. Entries equal on all three
 * (to two decimals, which is what the page shows) share a place, and the next place is skipped:
 * 1, 1, 3. Unranked entries get no place.
 */
final class Placer
{
    /**
     * @param array<int, Standing> $standings
     * @return array<int, int> entry id => place, best first
     */
    public function places(array $standings): array
    {
        $ranked = array_values(array_filter($standings, fn (Standing $s): bool => $s->ranked()));
        usort($ranked, fn (Standing $a, Standing $b): int => [$this->key($b), $a->entryId] <=> [$this->key($a), $b->entryId]);

        $places = [];
        $previous = null;
        $place = 0;
        foreach ($ranked as $i => $standing) {
            $key = $this->key($standing);
            if ($key !== $previous) {
                $place = $i + 1;
                $previous = $key;
            }
            $places[$standing->entryId] = $place;
        }

        return $places;
    }

    /**
     * The best ranked entry on each criterion (ties share the award). Nothing with fewer than two
     * criteria: one criterion's award would only repeat the winner.
     *
     * @param array<int, Standing> $standings
     * @param list<int> $criteria
     * @return array<int, list<int>> criterion id => entry ids
     */
    public function awards(array $standings, array $criteria): array
    {
        if (count($criteria) < 2) {
            return [];
        }

        $awards = [];
        foreach ($criteria as $criterion) {
            $best = null;
            $winners = [];
            foreach ($standings as $standing) {
                $value = $standing->criteria[$criterion] ?? null;
                if (! $standing->ranked() || $value === null) {
                    continue;
                }
                $value = round($value, 2);
                if ($best === null || $value > $best) {
                    $best = $value;
                    $winners = [$standing->entryId];
                } elseif ($value === $best) {
                    $winners[] = $standing->entryId;
                }
            }
            if ($winners !== []) {
                sort($winners);
                $awards[$criterion] = $winners;
            }
        }

        return $awards;
    }

    /** @return array{float, float, int} */
    private function key(Standing $s): array
    {
        return [round($s->score ?? 0.0, 2), round($s->judge ?? -1.0, 2), $s->raters];
    }
}
