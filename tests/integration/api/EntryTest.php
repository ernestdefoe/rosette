<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Tests\integration\RosetteTestCase;
use PHPUnit\Framework\Attributes\Test;

class EntryTest extends RosetteTestCase
{
    #[Test]
    public function a_member_enters_a_link_once_and_the_limit_holds(): void
    {
        $id = $this->contest();

        $this->entryId(3, $id);
        $this->assertSame(422, $this->enter(3, $id, ['title' => 'Second'])->getStatusCode());
        $this->assertSame(1, $this->database()->table('rosette_entries')->count());
        $this->assertSame(1, (int) $this->database()->table('rosette_contests')->value('entry_count'));
    }

    #[Test]
    public function links_must_be_web_addresses_on_the_listed_sites(): void
    {
        $id = $this->contest(['link_hosts' => 'itch.io, github.com']);

        $this->assertSame(422, $this->enter(3, $id, ['url' => 'javascript:alert(1)'])->getStatusCode());
        $this->assertSame(422, $this->enter(3, $id, ['url' => 'https://evil.example/itch.io'])->getStatusCode());
        $this->assertSame(201, $this->enter(3, $id, ['url' => 'https://ana.itch.io/lantern'])->getStatusCode());
    }

    #[Test]
    public function a_discussion_entry_must_be_the_members_own_and_visible(): void
    {
        $id = $this->contest(['entry_types' => 'link,discussion', 'hide_entrants' => false]);

        $this->assertSame(422, $this->enter(4, $id, ['type' => 'discussion', 'discussionId' => 2, 'url' => null])->getStatusCode());
        $this->assertSame(422, $this->enter(3, $id, ['type' => 'discussion', 'discussionId' => 1, 'url' => null])->getStatusCode());
        $this->assertSame(422, $this->enter(3, $id, ['type' => 'discussion', 'discussionId' => 3, 'url' => null])->getStatusCode());
        $this->assertSame(201, $this->enter(3, $id, ['type' => 'discussion', 'discussionId' => 2, 'url' => null])->getStatusCode());
    }

    #[Test]
    public function types_the_contest_does_not_take_are_refused(): void
    {
        $id = $this->contest(['entry_types' => 'discussion']);

        $this->assertSame(422, $this->enter(3, $id)->getStatusCode());
        $this->assertSame(422, $this->enter(3, $id, ['type' => 'file', 'uploadId' => 1])->getStatusCode());
    }

    #[Test]
    public function entries_are_closed_before_and_after_and_late_in_the_grace_period(): void
    {
        $id = $this->contest(['opens_at' => Carbon::now()->addHour(), 'submissions_close_at' => Carbon::now()->addDay(), 'grace_minutes' => 30]);
        $this->assertSame(422, $this->enter(3, $id)->getStatusCode());

        $this->travel(Carbon::now()->addDay()->addMinutes(10));
        $entry = $this->entryId(3, $id);
        $this->assertTrue((bool) $this->database()->table('rosette_entries')->where('id', $entry)->value('late'));

        $this->travel(Carbon::now()->addHour());
        $this->assertSame(422, $this->enter(4, $id)->getStatusCode());
    }

    #[Test]
    public function the_owner_edits_until_entries_close_and_then_it_is_frozen(): void
    {
        $id = $this->contest();
        $entry = $this->entryId(3, $id);
        $patch = fn (array $attributes) => $this->send($this->request('PATCH', "/api/rosette-entries/$entry", ['authenticatedAs' => 3, 'json' => ['data' => [
            'type' => 'rosette-entries', 'id' => (string) $entry, 'attributes' => $attributes,
        ]]]));

        $this->assertSame(200, $patch(['title' => 'Lantern Keeper DX'])->getStatusCode());
        $this->travel(Carbon::now()->addDays(2));
        $this->assertSame(422, $patch(['title' => 'Sneaky fix'])->getStatusCode());
        $this->assertSame('Lantern Keeper DX', $this->database()->table('rosette_entries')->value('title'));
    }

    #[Test]
    public function entrants_stay_hidden_until_results_except_from_the_team_and_organiser(): void
    {
        $id = $this->contest();
        $entry = $this->entryId(3, $id);

        $other = $this->json($this->get("/api/rosette-entries/$entry", 4))['data'];
        $this->assertArrayNotHasKey('user', $other['relationships'] ?? []);
        $this->assertArrayHasKey('user', $this->json($this->get("/api/rosette-entries/$entry", 3))['data']['relationships']);
        $this->assertArrayHasKey('user', $this->json($this->get("/api/rosette-entries/$entry", 2))['data']['relationships']);

        // A profile can't unmask it either.
        $list = $this->json($this->get('/api/rosette-entries', 4, ['filter' => ['user' => '3']]))['data'];
        $this->assertSame([], $list);
    }

    #[Test]
    public function moderated_entries_wait_for_the_organiser(): void
    {
        $id = $this->contest(['moderate_entries' => true]);
        $entry = $this->entryId(3, $id);

        $this->assertSame(404, $this->get("/api/rosette-entries/$entry", 4)->getStatusCode());
        $this->assertSame(0, (int) $this->database()->table('rosette_contests')->value('entry_count'));

        $response = $this->send($this->request('PATCH', "/api/rosette-entries/$entry", ['authenticatedAs' => 2, 'json' => ['data' => [
            'type' => 'rosette-entries', 'id' => (string) $entry, 'attributes' => ['approved' => true],
        ]]]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(200, $this->get("/api/rosette-entries/$entry", 4)->getStatusCode());
        $this->assertSame(1, (int) $this->database()->table('rosette_contests')->value('entry_count'));
    }

    #[Test]
    public function a_member_cannot_approve_their_own_entry(): void
    {
        $id = $this->contest(['moderate_entries' => true]);
        $entry = $this->entryId(3, $id);

        $this->send($this->request('PATCH', "/api/rosette-entries/$entry", ['authenticatedAs' => 3, 'json' => ['data' => [
            'type' => 'rosette-entries', 'id' => (string) $entry, 'attributes' => ['approved' => true],
        ]]]));
        $this->assertNull($this->database()->table('rosette_entries')->value('approved_at'));
    }

    #[Test]
    public function a_team_is_invited_accepted_and_capped(): void
    {
        $id = $this->contest(['team_size' => 2]);
        $entry = $this->entryId(3, $id);
        $invite = fn (int $user) => $this->send($this->request('POST', '/api/rosette-entry-members', ['authenticatedAs' => 3, 'json' => ['data' => [
            'type' => 'rosette-entry-members',
            'relationships' => ['entry' => ['data' => ['type' => 'rosette-entries', 'id' => (string) $entry]], 'user' => ['data' => ['type' => 'users', 'id' => (string) $user]]],
        ]]]));

        $first = $invite(4);
        $this->assertSame(201, $first->getStatusCode(), (string) $first->getBody());
        $this->assertSame(422, $invite(5)->getStatusCode());
        $this->assertSame(1, $this->database()->table('notifications')->where('type', 'rosetteTeam')->where('user_id', 4)->count());

        $member = (int) $this->json($first)['data']['id'];
        $accept = fn (int $as) => $this->send($this->request('PATCH', "/api/rosette-entry-members/$member", ['authenticatedAs' => $as, 'json' => ['data' => [
            'type' => 'rosette-entry-members', 'id' => (string) $member, 'attributes' => ['status' => 'accepted'],
        ]]]));
        $this->assertSame(403, $accept(5)->getStatusCode());
        $this->assertSame(200, $accept(4)->getStatusCode());

        // Ben is on a team now, so he has used his one entry.
        $this->assertSame(422, $this->enter(4, $id)->getStatusCode());
    }

    private function cover(int $as, int $entry): int
    {
        $image = imagecreatetruecolor(200, 120);
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        $stream = new \Laminas\Diactoros\Stream('php://temp', 'wb+');
        $stream->write($bytes);
        $stream->rewind();

        return $this->send($this->request('POST', "/api/rosette-entries/$entry/cover", ['authenticatedAs' => $as])
            ->withUploadedFiles(['cover' => new \Laminas\Diactoros\UploadedFile($stream, strlen($bytes), UPLOAD_ERR_OK, 'x.svg', 'image/svg+xml')]))->getStatusCode();
    }

    #[Test]
    public function the_cover_is_re_encoded_and_frozen_with_the_entry(): void
    {
        $id = $this->contest();
        $entry = $this->entryId(3, $id);

        $this->assertSame(200, $this->cover(3, $entry));
        $cover = (string) $this->database()->table('rosette_entries')->value('cover');
        $this->assertMatchesRegularExpression('~^covers/[0-9a-f]{40}\.webp$~', $cover);

        $this->travel(Carbon::now()->addDays(2));
        $this->assertSame(422, $this->cover(3, $entry));
        $this->assertSame($cover, (string) $this->database()->table('rosette_entries')->value('cover'));
        $this->assertSame(200, $this->cover(2, $entry));
    }

    #[Test]
    public function team_invitations_are_rate_limited(): void
    {
        $id = $this->contest(['team_size' => 3]);
        $entry = $this->entryId(3, $id);
        // Ten invitations alerted in the last ten minutes (the team rows removed again since).
        for ($i = 0; $i < 10; $i++) {
            $this->database()->table('notifications')->insert(['user_id' => 4 + ($i % 4), 'from_user_id' => 3, 'type' => 'rosetteTeam', 'subject_id' => 1, 'data' => '{"contest":1}', 'created_at' => Carbon::now()]);
        }

        $response = $this->send($this->request('POST', '/api/rosette-entry-members', ['authenticatedAs' => 3, 'json' => ['data' => [
            'type' => 'rosette-entry-members',
            'relationships' => ['entry' => ['data' => ['type' => 'rosette-entries', 'id' => (string) $entry]], 'user' => ['data' => ['type' => 'users', 'id' => '6']]],
        ]]]));
        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame(0, $this->database()->table('rosette_entry_members')->count());
    }

    #[Test]
    public function an_invitation_follows_the_entry_rules(): void
    {
        $id = $this->contest(['format' => 'mixed']);
        $this->database()->table('rosette_judges')->insert(['contest_id' => $id, 'user_id' => 7]);
        $entry = $this->entryId(3, $id);
        $invite = fn (int $user) => $this->send($this->request('POST', '/api/rosette-entry-members', ['authenticatedAs' => 3, 'json' => ['data' => [
            'type' => 'rosette-entry-members',
            'relationships' => ['entry' => ['data' => ['type' => 'rosette-entries', 'id' => (string) $entry]], 'user' => ['data' => ['type' => 'users', 'id' => (string) $user]]],
        ]]]))->getStatusCode();

        // A judge can't be invited; and one made a judge after the invitation can't accept it.
        $this->assertSame(422, $invite(7));
        $this->assertSame(201, $invite(4));
        $this->database()->table('rosette_judges')->insert(['contest_id' => $id, 'user_id' => 4]);
        $member = (int) $this->database()->table('rosette_entry_members')->value('id');
        $status = $this->send($this->request('PATCH', "/api/rosette-entry-members/$member", ['authenticatedAs' => 4, 'json' => ['data' => [
            'type' => 'rosette-entry-members', 'id' => (string) $member, 'attributes' => ['status' => 'accepted'],
        ]]]))->getStatusCode();
        $this->assertSame(422, $status);
        $this->assertSame('invited', $this->database()->table('rosette_entry_members')->value('status'));
    }

    #[Test]
    public function each_invitation_is_its_own_alert(): void
    {
        $id = $this->contest(['team_size' => 3]);
        $entry = $this->entryId(3, $id);
        foreach ([4, 5] as $user) {
            $this->send($this->request('POST', '/api/rosette-entry-members', ['authenticatedAs' => 3, 'json' => ['data' => [
                'type' => 'rosette-entry-members',
                'relationships' => ['entry' => ['data' => ['type' => 'rosette-entries', 'id' => (string) $entry]], 'user' => ['data' => ['type' => 'users', 'id' => (string) $user]]],
            ]]]));
        }

        // The first invitation's alert is still there after the second was sent.
        $alerts = $this->database()->table('notifications')->where('type', 'rosetteTeam')->where('is_deleted', false)->pluck('user_id')->all();
        $this->assertEqualsCanonicalizing([4, 5], array_map(intval(...), $alerts));
    }
}
