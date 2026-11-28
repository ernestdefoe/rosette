<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Tests\integration\RosetteTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 🚨 A page of entries costs the same number of queries for 1 entry or 20, for a guest, a member who
 * rated them and the organiser, and so does a page of discussions with contests on it.
 */
class QueryCountTest extends RosetteTestCase
{
    private function seed(int $contestId, int $count, int $from): void
    {
        $now = Carbon::now();
        for ($i = 0; $i < $count; $i++) {
            $user = $from + $i;
            $this->database()->table('users')->insert(['id' => $user, 'username' => "maker$user", 'email' => "maker$user@machine.local", 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => $now->copy()->subYear()]);
            $entry = (int) $this->database()->table('rosette_entries')->insertGetId([
                'contest_id' => $contestId, 'user_id' => $user, 'slot' => 1, 'type' => 'link', 'url' => 'https://x.itch.io/'.$user, 'title' => "Game $user",
                'approved_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->database()->table('rosette_entry_members')->insert(['entry_id' => $entry, 'user_id' => 5, 'seat' => 1, 'status' => 'invited', 'created_at' => $now]);
            foreach ($this->criteria($contestId) as $criterion) {
                $this->database()->table('rosette_ratings')->insert(['contest_id' => $contestId, 'entry_id' => $entry, 'criterion_id' => $criterion, 'user_id' => 4, 'value' => 3, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->database()->table('rosette_views')->insert(['entry_id' => $entry, 'user_id' => 4, 'created_at' => $now]);
        }
    }

    private function queries(string $path, array $query, ?int $as): int
    {
        $request = $this->request('GET', $path, $as !== null ? ['authenticatedAs' => $as] : [])->withQueryParams($query);
        $this->send($request);

        $count = 0;
        $this->database()->listen(function () use (&$count): void {
            $count++;
        });
        $response = $this->send($request);
        $this->assertSame(200, $response->getStatusCode(), substr((string) $response->getBody(), 0, 1000));

        return $count;
    }

    #[Test]
    public function a_page_of_entries_costs_the_same_for_one_or_twenty(): void
    {
        $id = $this->contest(['opens_at' => Carbon::now()->subDays(3), 'submissions_close_at' => Carbon::now()->subDay()]);
        $query = ['filter' => ['contest' => (string) $id, 'order' => 'shuffle'], 'include' => 'members.user,user', 'page' => ['limit' => 24]];

        $this->seed($id, 1, 100);
        $before = array_map(fn (?int $as) => $this->queries('/api/rosette-entries', $query, $as), [null, 4, 2]);
        $this->seed($id, 19, 200);
        $after = array_map(fn (?int $as) => $this->queries('/api/rosette-entries', $query, $as), [null, 4, 2]);

        $this->assertSame($before, $after);
    }

    /** How many queries a discussion list runs against Rosette's tables. */
    private function rosetteQueries(): int
    {
        $count = 0;
        $this->database()->listen(function ($query) use (&$count): void {
            $count += str_contains($query->sql, 'rosette_') ? 1 : 0;
        });
        $this->assertSame(200, $this->get('/api/discussions', 4)->getStatusCode());

        return $count;
    }

    #[Test]
    public function a_forum_without_contests_runs_no_rosette_query_on_the_discussion_list(): void
    {
        $this->assertSame(0, $this->rosetteQueries());
    }

    #[Test]
    public function a_page_of_discussions_with_contests_runs_one(): void
    {
        $this->contest();
        $this->database()->table('rosette_contests')->insert([
            'discussion_id' => 2, 'user_id' => 2, 'kind' => 'contest', 'published_at' => Carbon::now(), 'opens_at' => Carbon::now(),
            'submissions_close_at' => Carbon::now()->addDay(), 'judging_close_at' => Carbon::now()->addDays(2), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);

        $this->assertSame(1, $this->rosetteQueries());
    }

    #[Test]
    public function members_without_the_view_permission_learn_nothing_about_contests(): void
    {
        $this->contest();
        $this->database()->table('group_permission')->where('permission', 'rosette.view')->delete();

        $discussion = $this->json($this->get('/api/discussions/1', 4))['data']['attributes'];
        $this->assertNull($discussion['rosetteContest'] ?? null);
    }
}
