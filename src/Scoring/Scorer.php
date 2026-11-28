<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Scoring;

/**
 * Turns ratings and votes into standings. Pure: no database, no clock, so every rule is unit-tested.
 *
 * - Every value is mapped to 0–100 first (1 → 0, the top of the scale → 100), and an entry's score is
 *   the weighted sum over the criteria.
 * - Judges: one score per judge and entry, counted only when that judge scored every criterion. With
 *   three or more judges and normalizing on, each judge's scores are standardized (their own mean and
 *   spread mapped onto everyone's), so one harsh or generous judge doesn't decide it. An entry's judges'
 *   score is the mean over the judges who scored it.
 * - Community ratings: per criterion, the top and bottom 10% are dropped once there are 10 ratings
 *   (trim on), then a Bayesian average pulls entries with few ratings toward the contest's mean for that
 *   criterion. Entries rated by fewer people than the minimum are listed but not ranked.
 * - Community votes: votes as a share of the most any entry got.
 * - Mixed: judgeWeight% judges + the rest community; an entry needs both parts to be ranked.
 */
final class Scorer
{
    /**
     * @param list<int> $entryIds
     * @param iterable<array{entry: int, criterion: int, user: int, value: int, judge: bool}> $ratings not voided
     * @param array<int, int> $votes entry id => votes not voided
     * @return array<int, Standing> entry id => standing
     */
    public function score(Sheet $sheet, array $entryIds, iterable $ratings, array $votes = []): array
    {
        $judged = [];
        $rated = [];
        foreach ($ratings as $r) {
            if (! isset($sheet->weights[$r['criterion']])) {
                continue;
            }
            $value = $sheet->percent($r['value']);
            if ($r['judge']) {
                $judged[$r['user']][$r['entry']][$r['criterion']] = $value;
            } else {
                $rated[$r['entry']][$r['criterion']][$r['user']] = $value;
            }
        }

        $judges = $sheet->usesJudges() ? $this->judges($sheet, $judged) : ['score' => [], 'criteria' => []];
        $community = $sheet->usesCommunity()
            ? ($sheet->usesVotes() ? $this->votes($votes) : $this->ratings($sheet, $rated))
            : ['score' => [], 'criteria' => [], 'raters' => []];

        $standings = [];
        foreach ($entryIds as $id) {
            $standings[$id] = $this->combine($sheet, $id, $judges, $community, $votes);
        }

        return $standings;
    }

    /**
     * @param array{score: array<int, float>, criteria: array<int, array<int, float>>} $judges
     * @param array{score: array<int, float>, criteria: array<int, array<int, float>>, raters: array<int, int>} $community
     * @param array<int, int> $votes
     */
    private function combine(Sheet $sheet, int $id, array $judges, array $community, array $votes): Standing
    {
        $j = $judges['score'][$id] ?? null;
        $c = $community['score'][$id] ?? null;
        $raters = $sheet->usesVotes() ? ($votes[$id] ?? 0) : ($community['raters'][$id] ?? 0);
        if ($sheet->usesVotes()) {
            $c ??= 0.0;
        }

        $unranked = null;
        if ($sheet->usesJudges() && $j === null) {
            $unranked = Standing::NO_JUDGES;
        } elseif ($sheet->usesCommunity() && ! $sheet->usesVotes() && $raters < $sheet->minRatings) {
            $unranked = Standing::FEW_RATINGS;
        }

        $w = $sheet->judgeWeight / 100;
        $score = match ($sheet->format) {
            'judges' => $j,
            'community' => $c,
            default => $j === null || $c === null ? null : $w * $j + (1 - $w) * $c,
        };

        $criteria = [];
        foreach (array_keys($sheet->weights) as $criterion) {
            $jc = $judges['criteria'][$id][$criterion] ?? null;
            $cc = $community['criteria'][$id][$criterion] ?? null;
            $value = match (true) {
                $jc !== null && $cc !== null => $w * $jc + (1 - $w) * $cc,
                default => $jc ?? $cc,
            };
            if ($value !== null) {
                $criteria[$criterion] = $value;
            }
        }

        return new Standing($id, $score, $j, $c, $raters, $criteria, $unranked);
    }

    /**
     * @param array<int, array<int, array<int, float>>> $judged judge => entry => criterion => 0–100
     * @return array{score: array<int, float>, criteria: array<int, array<int, float>>}
     */
    private function judges(Sheet $sheet, array $judged): array
    {
        $raw = [];
        $perCriterion = [];
        foreach ($judged as $judge => $entries) {
            foreach ($entries as $entry => $values) {
                if (count(array_intersect_key($sheet->weights, $values)) < count($sheet->weights)) {
                    continue;
                }
                $raw[$judge][$entry] = $this->weighted($sheet, $values);
                foreach ($values as $criterion => $value) {
                    $perCriterion[$entry][$criterion][] = $value;
                }
            }
        }

        $adjusted = $sheet->normalize && count(array_filter($raw, fn (array $e): bool => count($e) >= 2)) >= 3
            ? $this->normalized($raw)
            : $raw;

        $byEntry = [];
        foreach ($adjusted as $entries) {
            foreach ($entries as $entry => $value) {
                $byEntry[$entry][] = $value;
            }
        }

        return [
            'score' => array_map(fn (array $v): float => array_sum($v) / count($v), $byEntry),
            'criteria' => array_map(fn (array $c): array => array_map(fn (array $v): float => array_sum($v) / count($v), $c), $perCriterion),
        ];
    }

    /**
     * Each judge's scores moved onto the pool's mean and spread: z = (x − their mean) / their spread.
     * A judge who gave every entry the same score says nothing about the order, so theirs become the mean.
     *
     * @param array<int, array<int, float>> $raw judge => entry => 0–100
     * @return array<int, array<int, float>>
     */
    private function normalized(array $raw): array
    {
        $all = array_merge(...array_map(array_values(...), array_values($raw)));
        [$mean, $spread] = $this->stats($all);

        $out = [];
        foreach ($raw as $judge => $entries) {
            [$m, $s] = $this->stats(array_values($entries));
            foreach ($entries as $entry => $value) {
                $z = $s > 0 ? ($value - $m) / $s : 0.0;
                $out[$judge][$entry] = max(0.0, min(100.0, $mean + $z * $spread));
            }
        }

        return $out;
    }

    /**
     * @param array<int, array<int, array<int, float>>> $rated entry => criterion => user => 0–100
     * @return array{score: array<int, float>, criteria: array<int, array<int, float>>, raters: array<int, int>}
     */
    private function ratings(Sheet $sheet, array $rated): array
    {
        $prior = [];
        foreach (array_keys($sheet->weights) as $criterion) {
            $all = [];
            foreach ($rated as $criteria) {
                array_push($all, ...array_values($criteria[$criterion] ?? []));
            }
            $prior[$criterion] = $all !== [] ? array_sum($all) / count($all) : 50.0;
        }

        $weight = max(1, $sheet->minRatings);
        $score = [];
        $perCriterion = [];
        $raters = [];
        foreach ($rated as $entry => $criteria) {
            $users = [];
            foreach (array_keys($sheet->weights) as $criterion) {
                $values = $criteria[$criterion] ?? [];
                $users += $values;
                $kept = $this->trimmed($sheet, array_values($values));
                $perCriterion[$entry][$criterion] = ($weight * $prior[$criterion] + array_sum($kept)) / ($weight + count($kept));
            }
            $raters[$entry] = count($users);
            $score[$entry] = $this->weighted($sheet, $perCriterion[$entry]);
        }

        return ['score' => $score, 'criteria' => $perCriterion, 'raters' => $raters];
    }

    /**
     * @param array<int, int> $votes
     * @return array{score: array<int, float>, criteria: array<int, array<int, float>>, raters: array<int, int>}
     */
    private function votes(array $votes): array
    {
        $most = max([0, ...array_values($votes)]);

        return [
            'score' => array_map(fn (int $n): float => $most > 0 ? $n / $most * 100 : 0.0, $votes),
            'criteria' => [],
            'raters' => $votes,
        ];
    }

    /**
     * @param list<float> $values
     * @return list<float>
     */
    private function trimmed(Sheet $sheet, array $values): array
    {
        $n = count($values);
        if (! $sheet->trim || $n < 10) {
            return $values;
        }
        sort($values);
        $cut = intdiv($n, 10);

        return array_slice($values, $cut, $n - 2 * $cut);
    }

    /** @param array<int, float> $values criterion => 0–100 */
    private function weighted(Sheet $sheet, array $values): float
    {
        $sum = 0.0;
        foreach ($sheet->weights as $criterion => $weight) {
            $sum += $weight / 100 * ($values[$criterion] ?? 0.0);
        }

        return $sum;
    }

    /**
     * @param list<float> $values
     * @return array{float, float} mean and population standard deviation
     */
    private function stats(array $values): array
    {
        $n = count($values);
        if ($n === 0) {
            return [0.0, 0.0];
        }
        $mean = array_sum($values) / $n;
        $variance = array_sum(array_map(fn (float $v): float => ($v - $mean) ** 2, $values)) / $n;

        return [$mean, sqrt($variance)];
    }
}
