<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration\api;

use ErnestDefoe\Rosette\Tests\integration\RosetteTestCase;
use PHPUnit\Framework\Attributes\Test;

class ContestTest extends RosetteTestCase
{
    #[Test]
    public function a_new_discussion_can_start_as_a_draft_jam_with_the_jam_defaults(): void
    {
        $response = $this->send($this->request('POST', '/api/discussions', ['authenticatedAs' => 2, 'json' => ['data' => [
            'type' => 'discussions',
            'attributes' => ['title' => 'Spring Jam', 'content' => 'Make a game in a weekend.', 'rosetteContest' => ['kind' => 'jam']],
        ]]]));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        $contest = $this->database()->table('rosette_contests')->first();
        $this->assertNotNull($contest);
        $this->assertSame('jam', $contest->kind);
        $this->assertNull($contest->published_at);
        // Names are translated (Fun, Theme, Polish); flarum/testing doesn't load extension locales, so check the weights.
        $this->assertSame([40, 30, 30], array_map(intval(...), $this->database()->table('rosette_criteria')->orderBy('position')->pluck('weight')->all()));
        $this->assertSame('1', (string) $this->database()->table('settings')->where('key', 'ernestdefoe-rosette.contest_count')->value('value'));
    }

    #[Test]
    public function members_who_may_not_run_contests_cannot_start_one(): void
    {
        $response = $this->send($this->request('POST', '/api/discussions', ['authenticatedAs' => 3, 'json' => ['data' => [
            'type' => 'discussions',
            'attributes' => ['title' => 'Sneaky', 'content' => 'Body text here.', 'rosetteContest' => ['kind' => 'jam']],
        ]]]));

        $this->assertContains($response->getStatusCode(), [201, 403, 422]);
        $this->assertSame(0, $this->database()->table('rosette_contests')->count());
    }

    #[Test]
    public function a_draft_is_seen_only_by_its_organiser_and_managers(): void
    {
        $id = $this->contest(['published_at' => null]);

        $this->assertSame(404, $this->get("/api/rosette-contests/$id", 3)->getStatusCode());
        $this->assertSame(404, $this->get("/api/rosette-contests/$id")->getStatusCode());
        $this->assertSame(200, $this->get("/api/rosette-contests/$id", 2)->getStatusCode());
        $this->assertSame(200, $this->get("/api/rosette-contests/$id", 1)->getStatusCode());
    }

    #[Test]
    public function the_contest_is_exactly_as_visible_as_its_discussion(): void
    {
        $id = $this->contest(['discussion_id' => 3]);

        $this->assertSame(404, $this->get("/api/rosette-contests/$id", 4)->getStatusCode());
        $this->assertSame(200, $this->get("/api/rosette-contests/$id", 1)->getStatusCode());
    }

    #[Test]
    public function the_theme_stays_secret_until_submissions_open(): void
    {
        $id = $this->contest(['opens_at' => \Carbon\Carbon::now()->addDay(), 'submissions_close_at' => \Carbon\Carbon::now()->addDays(2)]);

        $public = $this->json($this->get("/api/rosette-contests/$id", 3))['data']['attributes'];
        $this->assertSame('upcoming', $public['phase']);
        $this->assertArrayNotHasKey('theme', $public);
        $this->assertSame('Only one light', $this->json($this->get("/api/rosette-contests/$id", 2))['data']['attributes']['theme']);
    }

    #[Test]
    public function weights_must_add_up_to_a_hundred_and_dates_must_be_in_order(): void
    {
        $id = $this->contest();
        $patch = fn (array $attributes) => $this->send($this->request('PATCH', "/api/rosette-contests/$id", ['authenticatedAs' => 2, 'json' => ['data' => [
            'type' => 'rosette-contests', 'id' => (string) $id, 'attributes' => $attributes,
        ]]]));

        $this->assertSame(422, $patch(['criteriaInput' => [['name' => 'Fun', 'weight' => 50], ['name' => 'Theme', 'weight' => 30]]])->getStatusCode());
        $this->assertSame(422, $patch(['judgingCloseAt' => \Carbon\Carbon::now()->subDay()->toIso8601String()])->getStatusCode());
        $this->assertSame(200, $patch(['criteriaInput' => [['name' => 'Fun', 'weight' => 60], ['name' => 'Theme', 'weight' => 40]]])->getStatusCode());
        $this->assertSame(['Fun', 'Theme'], $this->database()->table('rosette_criteria')->where('contest_id', $id)->orderBy('position')->pluck('name')->all());
    }

    #[Test]
    public function only_the_organiser_and_managers_edit_and_prizes_need_their_own_permission(): void
    {
        $id = $this->contest();
        $patch = fn (int $as, array $attributes) => $this->send($this->request('PATCH', "/api/rosette-contests/$id", ['authenticatedAs' => $as, 'json' => ['data' => [
            'type' => 'rosette-contests', 'id' => (string) $id, 'attributes' => $attributes,
        ]]]));

        $this->assertSame(403, $patch(3, ['theme' => 'Mine now'])->getStatusCode());
        $this->assertSame(200, $patch(2, ['theme' => 'Two lights'])->getStatusCode());

        // Prizes need their own permission (points also need FoF Gamification: see the test below).
        $patch(2, ['rewardBadgeId' => 1]);
        $this->assertNull($this->database()->table('rosette_contests')->where('id', $id)->value('reward_badge_id'));
        $patch(1, ['rewardBadgeId' => 1]);
        $this->assertSame(1, (int) $this->database()->table('rosette_contests')->where('id', $id)->value('reward_badge_id'));
    }

    #[Test]
    public function scoring_is_locked_once_judging_starts_except_for_managers_who_are_audited(): void
    {
        $id = $this->contest(['opens_at' => \Carbon\Carbon::now()->subDays(3), 'submissions_close_at' => \Carbon\Carbon::now()->subDay()]);
        $patch = fn (int $as) => $this->send($this->request('PATCH', "/api/rosette-contests/$id", ['authenticatedAs' => $as, 'json' => ['data' => [
            'type' => 'rosette-contests', 'id' => (string) $id, 'attributes' => ['scale' => 10],
        ]]]));

        $this->database()->table('group_permission')->where('permission', 'rosette.manage')->delete();
        $this->database()->table('rosette_contests')->where('id', $id)->update(['user_id' => 3]);
        $this->database()->table('group_permission')->insert(['permission' => 'rosette.run', 'group_id' => 3]);

        $this->assertSame(422, $patch(3)->getStatusCode());
        $this->assertSame(200, $patch(1)->getStatusCode());
        $this->assertSame('scoring_changed', $this->database()->table('rosette_audit')->value('action'));
    }

    private function patch(int $as, int $id, array $attributes): int
    {
        return $this->send($this->request('PATCH', "/api/rosette-contests/$id", ['authenticatedAs' => $as, 'json' => ['data' => [
            'type' => 'rosette-contests', 'id' => (string) $id, 'attributes' => $attributes,
        ]]]))->getStatusCode();
    }

    #[Test]
    public function unpublishing_in_the_same_save_does_not_unlock_scoring(): void
    {
        $id = $this->contest(['user_id' => 3, 'opens_at' => \Carbon\Carbon::now()->subDays(3), 'submissions_close_at' => \Carbon\Carbon::now()->subDay()]);
        $this->database()->table('group_permission')->where('permission', 'rosette.manage')->delete();
        $this->database()->table('group_permission')->insert(['permission' => 'rosette.run', 'group_id' => 3]);

        $this->assertSame(422, $this->patch(3, $id, ['published' => false, 'scale' => 10]));
        $this->assertSame(422, $this->patch(3, $id, ['judgingCloseAt' => \Carbon\Carbon::now()->addDays(30)->toIso8601String(), 'opensAt' => \Carbon\Carbon::now()->addDays(20)->toIso8601String(), 'submissionsCloseAt' => \Carbon\Carbon::now()->addDays(25)->toIso8601String(), 'scale' => 10]));
        $this->assertSame(5, (int) $this->database()->table('rosette_contests')->value('scale'));
    }

    #[Test]
    public function the_schedule_is_fixed_once_results_are_out(): void
    {
        $id = $this->contest(['results_at' => \Carbon\Carbon::now()]);

        $this->assertSame(422, $this->patch(2, $id, ['judgingCloseAt' => \Carbon\Carbon::now()->addDays(9)->toIso8601String()]));
        $this->assertSame(200, $this->patch(2, $id, ['theme' => 'Still fine']));
    }

    #[Test]
    public function entrants_cannot_be_hidden_when_discussions_are_entered(): void
    {
        $id = $this->contest();

        $this->assertSame(422, $this->patch(2, $id, ['entryTypes' => ['link', 'discussion'], 'hideEntrants' => true]));
        $this->assertSame(200, $this->patch(2, $id, ['entryTypes' => ['link', 'discussion'], 'hideEntrants' => false]));
    }

    #[Test]
    public function judges_must_be_real_members(): void
    {
        $id = $this->contest(['format' => 'judges']);

        $this->assertSame(200, $this->patch(2, $id, ['judgeIds' => [7, 99999]]));
        $this->assertSame([7], array_map(intval(...), $this->database()->table('rosette_judges')->pluck('user_id')->all()));
    }

    #[Test]
    public function podium_points_cannot_be_set_without_fof_gamification(): void
    {
        $id = $this->contest();

        $this->patch(1, $id, ['rewardPoints' => [100, 50, 25]]);
        $this->assertNull($this->database()->table('rosette_contests')->where('id', $id)->value('reward_points'));
    }
}
