<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\unit;

use ErnestDefoe\Rosette\Scoring\Placer;
use ErnestDefoe\Rosette\Scoring\Scorer;
use ErnestDefoe\Rosette\Scoring\Sheet;
use ErnestDefoe\Rosette\Scoring\Standing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ScorerTest extends TestCase
{
    /** Criteria 1 (Fun 40), 2 (Theme 30), 3 (Polish 30), on a 1–5 scale. */
    private function sheet(string $format = 'community', string $style = 'ratings', int $min = 1, bool $normalize = true, bool $trim = true, int $judgeWeight = 60): Sheet
    {
        return new Sheet([1 => 40, 2 => 30, 3 => 30], 5, $format, $style, $judgeWeight, $normalize, $min, $trim);
    }

    /**
     * @param array<int, array<int, int>> $byUser user => [fun, theme, polish]
     * @return list<array{entry: int, criterion: int, user: int, value: int, judge: bool}>
     */
    private function rate(int $entry, array $byUser, bool $judge = false): array
    {
        $rows = [];
        foreach ($byUser as $user => $values) {
            foreach ($values as $i => $value) {
                $rows[] = ['entry' => $entry, 'criterion' => $i + 1, 'user' => $user, 'value' => $value, 'judge' => $judge];
            }
        }

        return $rows;
    }

    #[Test]
    public function values_map_to_zero_to_a_hundred_and_weights_apply(): void
    {
        $standings = (new Scorer())->score($this->sheet(min: 0), [1, 2], [
            ...$this->rate(1, [10 => [5, 5, 5]]),
            ...$this->rate(2, [10 => [1, 1, 1]]),
        ]);

        // With a prior weight of one rating (minimum 0 → 1), each entry is pulled halfway to the mean (50).
        $this->assertEqualsWithDelta(75.0, $standings[1]->community, 0.001);
        $this->assertEqualsWithDelta(25.0, $standings[2]->community, 0.001);
        $this->assertSame(1, $standings[1]->raters);
    }

    #[Test]
    public function few_ratings_cannot_beat_many_and_are_unranked_below_the_minimum(): void
    {
        $many = [];
        for ($u = 100; $u < 140; $u++) {
            $many[$u] = [4, 4, 4];
        }
        $standings = (new Scorer())->score($this->sheet(min: 5), [1, 2], [
            ...$this->rate(1, [10 => [5, 5, 5], 11 => [5, 5, 5]]),
            ...$this->rate(2, $many),
        ]);

        $this->assertSame(Standing::FEW_RATINGS, $standings[1]->unranked);
        $this->assertTrue($standings[2]->ranked());
        $this->assertSame([2 => 1], (new Placer())->places($standings));
    }

    #[Test]
    public function the_top_and_bottom_tenth_are_dropped_from_ten_ratings(): void
    {
        $users = [];
        for ($u = 1; $u <= 9; $u++) {
            $users[$u] = [3, 3, 3];
        }
        $users[50] = [5, 5, 5]; // one outlier among ten

        $trimmed = (new Scorer())->score($this->sheet(min: 1), [1], $this->rate(1, $users));
        $kept = (new Scorer())->score($this->sheet(min: 1, trim: false), [1], $this->rate(1, $users));

        // Trimmed: 8 ratings of 50 (one 3 dropped from the bottom, the 5 from the top).
        $this->assertEqualsWithDelta(50 + (55 - 50) / 9, $trimmed[1]->community, 0.01);
        $this->assertGreaterThan($trimmed[1]->community, $kept[1]->community);
        $this->assertSame(10, $trimmed[1]->raters);
    }

    #[Test]
    public function judges_only_count_entries_they_scored_in_full(): void
    {
        $standings = (new Scorer())->score($this->sheet('judges', normalize: false), [1, 2], [
            ...$this->rate(1, [7 => [5, 5, 5], 8 => [3, 3, 3]], true),
            ['entry' => 2, 'criterion' => 1, 'user' => 7, 'value' => 5, 'judge' => true],
        ]);

        $this->assertEqualsWithDelta(75.0, $standings[1]->judge, 0.001);
        $this->assertSame(Standing::NO_JUDGES, $standings[2]->unranked);
    }

    #[Test]
    public function normalizing_stops_one_wide_ranging_judge_deciding(): void
    {
        // Judges 7 and 8 mark within a narrow band and prefer entry 2; judge 9 uses the whole scale and
        // prefers entry 1. Raw averages let judge 9's spread decide; standardized, two judges outvote one.
        $ratings = [
            ...$this->rate(1, [7 => [3, 3, 3], 8 => [3, 3, 3], 9 => [5, 5, 5]], true),
            ...$this->rate(2, [7 => [4, 4, 4], 8 => [4, 4, 4], 9 => [2, 2, 2]], true),
            ...$this->rate(3, [7 => [2, 2, 2], 8 => [2, 2, 2], 9 => [1, 1, 1]], true),
        ];
        $raw = (new Scorer())->score($this->sheet('judges', normalize: false), [1, 2, 3], $ratings);
        $fair = (new Scorer())->score($this->sheet('judges'), [1, 2, 3], $ratings);

        $this->assertSame(1, (new Placer())->places($raw)[1]);
        $this->assertSame(1, (new Placer())->places($fair)[2]);
    }

    #[Test]
    public function mixed_weights_judges_and_community_and_needs_both(): void
    {
        $standings = (new Scorer())->score($this->sheet('mixed', min: 0, judgeWeight: 60), [1, 2], [
            ...$this->rate(1, [7 => [5, 5, 5]], true),
            ...$this->rate(1, [10 => [1, 1, 1]]),
            ...$this->rate(2, [10 => [5, 5, 5]]),
        ]);

        // Judges 100, community (one 0 pulled halfway to the mean of 50) 25 → 0.6 × 100 + 0.4 × 25.
        $this->assertEqualsWithDelta(70.0, $standings[1]->score, 0.001);
        $this->assertSame(Standing::NO_JUDGES, $standings[2]->unranked);
    }

    #[Test]
    public function votes_are_a_share_of_the_most_votes(): void
    {
        $standings = (new Scorer())->score($this->sheet(style: 'votes', min: 99), [1, 2, 3], [], [1 => 8, 2 => 4]);

        $this->assertEqualsWithDelta(100.0, $standings[1]->score, 0.001);
        $this->assertEqualsWithDelta(50.0, $standings[2]->score, 0.001);
        $this->assertEqualsWithDelta(0.0, $standings[3]->score, 0.001);
        $this->assertTrue($standings[3]->ranked());
        $this->assertSame([1 => 1, 2 => 2, 3 => 3], (new Placer())->places($standings));
    }

    #[Test]
    public function equal_entries_share_a_place_and_the_next_place_is_skipped(): void
    {
        $standings = (new Scorer())->score($this->sheet(style: 'votes'), [1, 2, 3], [], [1 => 5, 2 => 5, 3 => 2]);

        $this->assertSame([1 => 1, 2 => 1, 3 => 3], (new Placer())->places($standings));
    }

    #[Test]
    public function category_awards_go_to_the_best_ranked_entry_on_each_criterion(): void
    {
        $standings = (new Scorer())->score($this->sheet(min: 0), [1, 2], [
            ...$this->rate(1, [10 => [5, 1, 3]]),
            ...$this->rate(2, [10 => [1, 5, 5]]),
        ]);

        $this->assertSame([1 => [1], 2 => [2], 3 => [2]], (new Placer())->awards($standings, [1, 2, 3]));
        $this->assertSame([], (new Placer())->awards($standings, [1]));
    }

    #[Test]
    public function ratings_for_a_removed_criterion_are_ignored(): void
    {
        $standings = (new Scorer())->score($this->sheet(min: 0), [1], [
            ['entry' => 1, 'criterion' => 99, 'user' => 10, 'value' => 5, 'judge' => false],
        ]);

        $this->assertSame(0, $standings[1]->raters);
    }
}
