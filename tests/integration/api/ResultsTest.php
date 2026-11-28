<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use ErnestDefoe\Rosette\Tests\integration\RosetteTestCase;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;

class ResultsTest extends RosetteTestCase
{
    /**
     * Three entries (Ana's, Cleo's, Dev's) rated by Ben, Organiser and Newbie, then judging closes.
     *
     * @return array{int, int, int, int}
     */
    private function rated(array $overrides = []): array
    {
        $id = $this->contest($overrides + ['provisional_hours' => 24]);
        $a = $this->entryId(3, $id);
        $c = $this->entryId(5, $id, ['title' => 'Moth']);
        $d = $this->entryId(6, $id, ['title' => 'Signal']);
        $this->travel(Carbon::now()->addDays(2));
        foreach ([4, 2] as $rater) {
            $this->rate($rater, $a, $id, [5, 5, 5]);
            $this->rate($rater, $c, $id, [4, 4, 4]);
            $this->rate($rater, $d, $id, [2, 2, 2]);
        }
        // Judging closed an hour ago: results are out and provisional for a day.
        $this->travel(Carbon::now()->addDay()->addHour());

        return [$id, $a, $c, $d];
    }

    /** @return array<int, int|null> entry id => place */
    private function places(): array
    {
        return array_map(fn ($p) => $p === null ? null : (int) $p, $this->database()->table('rosette_entries')->orderBy('id')->pluck('placement', 'id')->all());
    }

    #[Test]
    public function opening_the_contest_after_judging_closes_writes_provisional_results(): void
    {
        [$id, $a, $c, $d] = $this->rated();

        $contest = $this->json($this->get("/api/rosette-contests/$id", 4))['data']['attributes'];
        $this->assertSame('provisional', $contest['phase']);
        $this->assertNotNull($contest['resultsAt']);
        $this->assertSame([$a => 1, $c => 2, $d => 3], $this->places());

        $list = $this->json($this->get('/api/rosette-entries', 4, ['filter' => ['contest' => (string) $id, 'order' => 'results']]))['data'];
        $this->assertSame([(string) $a, (string) $c, (string) $d], array_column($list, 'id'));
        $this->assertSame(1, $list[0]['attributes']['placement']);
        // Results are out, so the team is named.
        $this->assertArrayHasKey('user', $list[0]['relationships']);
    }

    #[Test]
    public function a_voided_rating_or_a_disqualification_reorders_provisional_results(): void
    {
        [$id, $a, $c] = $this->rated();
        $this->get("/api/rosette-contests/$id", 4);

        $response = $this->send($this->request('PATCH', "/api/rosette-entries/$a", ['authenticatedAs' => 2, 'json' => ['data' => [
            'type' => 'rosette-entries', 'id' => (string) $a, 'attributes' => ['disqualified' => true, 'disqualifyReason' => 'Made before the jam'],
        ]]]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertNull($this->places()[$a]);
        $this->assertSame(1, $this->places()[$c]);

        $void = $this->send($this->request('POST', "/api/rosette-entries/$c/void", ['authenticatedAs' => 2, 'json' => ['userId' => 4, 'reason' => 'Same network']]));
        $this->assertSame(200, $void->getStatusCode(), (string) $void->getBody());
        $this->assertSame(2, $this->database()->table('rosette_audit')->where('action', 'voided')->count() + 1);
        $this->assertNotNull($this->database()->table('rosette_ratings')->where('entry_id', $c)->where('user_id', 4)->value('voided_at'));
    }

    #[Test]
    public function members_cannot_void_or_see_the_integrity_review(): void
    {
        [$id, , $c] = $this->rated();

        $this->assertSame(403, $this->send($this->request('POST', "/api/rosette-entries/$c/void", ['authenticatedAs' => 4, 'json' => ['userId' => 2]]))->getStatusCode());
        $this->assertSame(403, $this->get("/api/rosette-contests/$id/integrity", 4)->getStatusCode());
        $this->assertSame(200, $this->get("/api/rosette-contests/$id/integrity", 2)->getStatusCode());
    }

    #[Test]
    public function results_turn_final_once_and_tell_everyone_who_entered(): void
    {
        [$id, $a] = $this->rated();
        $finalized = 0;
        $this->app()->getContainer()->make(Dispatcher::class)->listen(ContestFinalized::class, function (ContestFinalized $e) use (&$finalized, $a): void {
            $finalized++;
            $this->assertSame(1, $e->placed()[3]);
            $this->assertEqualsCanonicalizing([3, 5, 6], $e->entrants());
        });

        $this->get("/api/rosette-contests/$id", 4);
        $this->travel(Carbon::now()->addDays(2));
        $this->get("/api/rosette-contests/$id", 4);
        $this->get("/api/rosette-contests/$id", 5);

        $this->assertSame(1, $finalized);
        $this->assertNotNull($this->database()->table('rosette_contests')->value('final_at'));
        $this->assertSame(3, $this->database()->table('notifications')->where('type', 'rosetteResults')->count());
        $data = json_decode((string) $this->database()->table('notifications')->where('type', 'rosetteResults')->where('user_id', 3)->value('data'), true);
        $this->assertSame(1, $data['place']);

        // Final results don't move.
        $this->send($this->request('POST', "/api/rosette-entries/$a/void", ['authenticatedAs' => 2, 'json' => ['userId' => 4]]));
        $this->assertSame(1, $this->places()[$a]);
    }

    #[Test]
    public function the_scheduler_does_the_same_without_anyone_opening_the_contest(): void
    {
        [$id, $a] = $this->rated(['provisional_hours' => 0]);

        $tick = $this->app()->getContainer()->make(\ErnestDefoe\Rosette\Console\TickCommand::class);
        $this->assertSame(0, $tick->run(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\NullOutput()));
        $this->assertSame(1, $this->places()[$a]);
        $this->assertNotNull($this->database()->table('rosette_contests')->where('id', $id)->value('final_at'));
    }

    #[Test]
    public function judging_opening_alerts_entrants_and_judges_once(): void
    {
        $id = $this->contest(['format' => 'mixed']);
        $this->database()->table('rosette_judges')->insert(['contest_id' => $id, 'user_id' => 7]);
        $this->entryId(3, $id);
        $this->travel(Carbon::now()->addDays(2));

        $this->get("/api/rosette-contests/$id", 4);
        $this->get("/api/rosette-contests/$id", 4);

        $this->assertSame([3, 7], array_map(intval(...), $this->database()->table('notifications')->where('type', 'rosetteJudging')->orderBy('user_id')->pluck('user_id')->all()));
    }
}
