<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Psr\Http\Message\ResponseInterface;

/**
 * Members used across the suite:
 *  1 admin, 2 organiser (moderator), 3 ana, 4 ben, 5 cleo, 6 dev (all members), 7 judge, 8 newbie (joined yesterday).
 *
 * A contest is seeded straight into the database (contest()), then everything else goes through the API.
 */
abstract class RosetteTestCase extends TestCase
{
    /** @var list<string> other extensions this test class needs on */
    protected array $alsoEnable = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension(...[...$this->alsoEnable, 'ernestdefoe-rosette']);

        $users = [];
        $names = [2 => 'organiser', 3 => 'ana', 4 => 'ben', 5 => 'cleo', 6 => 'dev', 7 => 'judge', 8 => 'newbie'];
        foreach ($names as $id => $name) {
            $users[] = [
                'id' => $id, 'username' => $name, 'email' => "$name@machine.local", 'is_email_confirmed' => 1, 'password' => 'x',
                'joined_at' => $id === 8 ? Carbon::now()->subDay() : Carbon::now()->subYear(), 'comment_count' => $id === 8 ? 0 : 10,
            ];
        }

        $this->prepareDatabase([
            User::class => $users,
            'group_user' => [['user_id' => 2, 'group_id' => Group::MODERATOR_ID]],
            'discussions' => [
                ['id' => 1, 'slug' => 'winter-jam', 'title' => 'Winter Jam', 'user_id' => 2, 'created_at' => Carbon::now(), 'first_post_id' => 1, 'comment_count' => 1, 'is_private' => 0],
                ['id' => 2, 'slug' => 'devlog', 'title' => 'Ana\'s devlog', 'user_id' => 3, 'created_at' => Carbon::now(), 'first_post_id' => 2, 'comment_count' => 1, 'is_private' => 0],
                ['id' => 3, 'slug' => 'hidden', 'title' => 'Hidden', 'user_id' => 3, 'created_at' => Carbon::now(), 'first_post_id' => 3, 'comment_count' => 1, 'is_private' => 0, 'hidden_at' => Carbon::now()],
            ],
            'posts' => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Rules</p></t>', 'created_at' => Carbon::now()->subDay()],
                ['id' => 2, 'discussion_id' => 2, 'number' => 1, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>My game</p></t>', 'created_at' => Carbon::now()->subDay()],
                ['id' => 3, 'discussion_id' => 3, 'number' => 1, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>Hidden</p></t>', 'created_at' => Carbon::now()->subDay()],
            ],
        ]);
    }

    /**
     * A published contest on discussion 1, run by member 2, taking entries now: closes in a day,
     * judging closes in three. Criteria 1 Fun 40, 2 Theme 30, 3 Polish 30 on a 1–5 scale.
     *
     * @param array<string, mixed> $overrides
     */
    protected function contest(array $overrides = []): int
    {
        $now = Carbon::now();
        $id = (int) $this->database()->table('rosette_contests')->insertGetId($overrides + [
            'discussion_id' => 1, 'user_id' => 2, 'kind' => 'jam', 'published_at' => $now, 'theme' => 'Only one light',
            'opens_at' => $now->copy()->subHour(), 'submissions_close_at' => $now->copy()->addDay(), 'judging_close_at' => $now->copy()->addDays(3),
            'entry_types' => 'link', 'team_size' => 3, 'entries_per_member' => 1, 'format' => 'community', 'community_style' => 'ratings',
            'min_ratings' => 1, 'require_open' => false, 'hide_entrants' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ([['Fun', 40], ['Theme', 30], ['Polish', 30]] as $i => [$name, $weight]) {
            $this->database()->table('rosette_criteria')->insert(['id' => $id * 10 + $i + 1, 'contest_id' => $id, 'name' => $name, 'weight' => $weight, 'position' => $i]);
        }
        // Through the repository, so the copy the booted app keeps in memory changes too.
        $settings = $this->app()->getContainer()->make(\Flarum\Settings\SettingsRepositoryInterface::class);
        $settings->set('ernestdefoe-rosette.contest_count', 1);
        $settings->set('ernestdefoe-rosette.published_count', 1);

        return $id;
    }

    /** @return list<int> the contest's criterion ids */
    protected function criteria(int $contestId): array
    {
        return [$contestId * 10 + 1, $contestId * 10 + 2, $contestId * 10 + 3];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    protected function enter(int $as, int $contestId, array $attributes = []): ResponseInterface
    {
        return $this->send($this->request('POST', '/api/rosette-entries', ['authenticatedAs' => $as, 'json' => ['data' => [
            'type' => 'rosette-entries',
            'attributes' => $attributes + ['type' => 'link', 'title' => 'Lantern Keeper', 'url' => 'https://example.itch.io/lantern'],
            'relationships' => ['contest' => ['data' => ['type' => 'rosette-contests', 'id' => (string) $contestId]]],
        ]]]));
    }

    /** @param array<string, mixed> $attributes */
    protected function entryId(int $as, int $contestId, array $attributes = []): int
    {
        $response = $this->enter($as, $contestId, $attributes);
        $this->assertSame(201, $response->getStatusCode(), substr((string) $response->getBody(), 0, 1500));

        return (int) $this->json($response)['data']['id'];
    }

    /** @param list<int> $values one per criterion */
    protected function rate(int $as, int $entryId, int $contestId, array $values, ?string $note = null): ResponseInterface
    {
        $body = ['values' => array_combine($this->criteria($contestId), $values)];
        if ($note !== null) {
            $body['note'] = $note;
        }

        return $this->send($this->request('POST', "/api/rosette-entries/$entryId/rating", ['authenticatedAs' => $as, 'json' => $body]));
    }

    protected function get(string $path, ?int $as = null, array $query = []): ResponseInterface
    {
        return $this->send($this->request('GET', $path, $as !== null ? ['authenticatedAs' => $as] : [])->withQueryParams($query));
    }

    /** @return array<string, mixed> */
    protected function json(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function travel(Carbon $to): void
    {
        Carbon::setTestNow($to);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
