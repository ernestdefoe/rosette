<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Tests\integration\RosetteTestCase;
use PHPUnit\Framework\Attributes\Test;

class RatingTest extends RosetteTestCase
{
    /** A contest in judging with Ana's entry in it. @return array{int, int} */
    private function judging(array $overrides = []): array
    {
        $id = $this->contest($overrides);
        $entry = $this->entryId(3, $id);
        $this->travel(Carbon::now()->addDays(2));

        return [$id, $entry];
    }

    #[Test]
    public function nobody_rates_before_judging_opens(): void
    {
        $id = $this->contest();
        $entry = $this->entryId(3, $id);

        $this->assertSame(422, $this->rate(4, $entry, $id, [4, 4, 4])->getStatusCode());
    }

    #[Test]
    public function a_member_rates_every_criterion_and_can_change_it(): void
    {
        [$id, $entry] = $this->judging();

        $this->assertSame(422, $this->send($this->request('POST', "/api/rosette-entries/$entry/rating", ['authenticatedAs' => 4, 'json' => ['values' => [$id * 10 + 1 => 4]]]))->getStatusCode());
        $this->assertSame(422, $this->rate(4, $entry, $id, [6, 4, 4])->getStatusCode());

        $response = $this->rate(4, $entry, $id, [4, 3, 5], 'Lovely lighting.');
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $attributes = $this->json($response)['data']['attributes'];
        $this->assertSame([(string) ($id * 10 + 1) => 4, (string) ($id * 10 + 2) => 3, (string) ($id * 10 + 3) => 5], array_map(intval(...), $attributes['myRating']));
        $this->assertSame('Lovely lighting.', $attributes['myNote']);

        $this->rate(4, $entry, $id, [5, 5, 5]);
        $this->assertSame(3, $this->database()->table('rosette_ratings')->count());
        $this->assertSame(1, (int) $this->database()->table('rosette_entries')->value('rater_count'));
    }

    #[Test]
    public function nobody_rates_their_own_entry_or_their_team_mates(): void
    {
        [$id, $entry] = $this->judging();

        $this->assertSame(422, $this->rate(3, $entry, $id, [5, 5, 5])->getStatusCode());
    }

    #[Test]
    public function the_contest_can_require_opening_the_entry_first(): void
    {
        [$id, $entry] = $this->judging(['require_open' => true]);

        $this->assertSame(422, $this->rate(4, $entry, $id, [4, 4, 4])->getStatusCode());
        $this->send($this->request('POST', "/api/rosette-entries/$entry/open", ['authenticatedAs' => 4]));
        $this->assertSame(200, $this->rate(4, $entry, $id, [4, 4, 4])->getStatusCode());
    }

    #[Test]
    public function voter_requirements_keep_new_accounts_out(): void
    {
        [$id, $entry] = $this->judging(['voter_min_days' => 7, 'voter_min_posts' => 5]);

        $this->assertSame(422, $this->rate(8, $entry, $id, [5, 5, 5])->getStatusCode());
        $this->assertSame(200, $this->rate(4, $entry, $id, [4, 4, 4])->getStatusCode());
    }

    #[Test]
    public function in_a_judged_contest_only_judges_score_and_their_scores_are_marked(): void
    {
        [$id, $entry] = $this->judging(['format' => 'judges']);
        $this->database()->table('rosette_judges')->insert(['contest_id' => $id, 'user_id' => 7]);

        $this->assertSame(422, $this->rate(4, $entry, $id, [4, 4, 4])->getStatusCode());
        $this->assertSame(200, $this->rate(7, $entry, $id, [4, 4, 4])->getStatusCode());
        $this->assertTrue((bool) $this->database()->table('rosette_ratings')->where('user_id', 7)->value('is_judge'));
        $this->assertSame(0, (int) $this->database()->table('rosette_entries')->value('rater_count'));
    }

    #[Test]
    public function votes_are_limited_one_per_entry_and_can_be_taken_back(): void
    {
        $id = $this->contest(['community_style' => 'votes', 'votes_per_member' => 1]);
        $a = $this->entryId(3, $id);
        $b = $this->entryId(5, $id, ['title' => 'Moth']);
        $this->travel(Carbon::now()->addDays(2));
        $vote = fn (int $entry, string $method = 'POST') => $this->send($this->request($method, "/api/rosette-entries/$entry/vote", ['authenticatedAs' => 4]));

        $this->assertSame(200, $vote($a)->getStatusCode());
        $this->assertSame(200, $vote($a)->getStatusCode());
        $this->assertSame(422, $vote($b)->getStatusCode());
        $this->assertSame(1, $this->database()->table('rosette_votes')->count());
        $this->assertSame(422, $this->rate(4, $b, $id, [4, 4, 4])->getStatusCode());

        $this->assertSame(200, $vote($a, 'DELETE')->getStatusCode());
        $this->assertSame(200, $vote($b)->getStatusCode());
        $this->assertSame(1, (int) $this->database()->table('rosette_entries')->where('id', $b)->value('rater_count'));
    }

    #[Test]
    public function rate_next_skips_own_and_rated_entries_and_prefers_the_least_rated(): void
    {
        $id = $this->contest();
        $a = $this->entryId(3, $id);
        $b = $this->entryId(5, $id, ['title' => 'Moth']);
        $c = $this->entryId(6, $id, ['title' => 'Signal']);
        $this->travel(Carbon::now()->addDays(2));
        $this->rate(4, $a, $id, [3, 3, 3]);
        $this->rate(4, $b, $id, [3, 3, 3]);

        $next = fn (int $as) => $this->json($this->get("/api/rosette-contests/$id/next", $as))['entryId'];

        // Cleo hasn't rated the two Ben rated, but Ana's and Dev's are on 1 and 0 ratings: Dev's first.
        $this->assertSame($c, $next(5));
        $this->assertSame($c, $next(4));
        $this->rate(4, $c, $id, [3, 3, 3]);
        $this->assertNull($next(4));
    }

    #[Test]
    public function a_void_survives_taking_the_rating_back_and_rating_again(): void
    {
        [$id, $entry] = $this->judging();
        $this->rate(4, $entry, $id, [5, 5, 5]);
        $this->send($this->request('POST', "/api/rosette-entries/$entry/void", ['authenticatedAs' => 2, 'json' => ['userId' => 4]]));

        $this->send($this->request('DELETE', "/api/rosette-entries/$entry/rating", ['authenticatedAs' => 4]));
        $this->rate(4, $entry, $id, [5, 5, 5]);

        $this->assertSame(3, $this->database()->table('rosette_ratings')->where('user_id', 4)->whereNotNull('voided_at')->count());
        $this->assertSame(0, (int) $this->database()->table('rosette_entries')->value('rater_count'));
    }
}
