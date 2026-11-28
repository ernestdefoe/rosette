<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Tests\integration\RosetteTestCase;
use PHPUnit\Framework\Attributes\Test;

/** Every write endpoint refuses guests, and a guest can read a public contest. */
class GuestWriteTest extends RosetteTestCase
{
    #[Test]
    public function guests_cannot_write_anything(): void
    {
        $id = $this->contest();
        $entry = $this->entryId(3, $id);
        $this->travel(Carbon::now()->addDays(2));

        $writes = [
            ['POST', '/api/rosette-contests'], ['PATCH', "/api/rosette-contests/$id"], ['DELETE', "/api/rosette-contests/$id"],
            ['POST', '/api/rosette-entries'], ['PATCH', "/api/rosette-entries/$entry"], ['DELETE', "/api/rosette-entries/$entry"],
            ['POST', "/api/rosette-entries/$entry/open"], ['POST', "/api/rosette-entries/$entry/rating"], ['DELETE', "/api/rosette-entries/$entry/rating"],
            ['POST', "/api/rosette-entries/$entry/vote"], ['DELETE', "/api/rosette-entries/$entry/vote"], ['POST', "/api/rosette-entries/$entry/cover"],
            ['POST', "/api/rosette-entries/$entry/void"], ['POST', '/api/rosette-entry-members'], ['GET', "/api/rosette-contests/$id/integrity"],
        ];
        foreach ($writes as [$method, $path]) {
            $status = $this->send($this->request($method, $path, ['json' => ['data' => ['type' => 'x', 'attributes' => []]]]))->getStatusCode();
            // 400 is a body refused before the actor is looked at: still nothing written.
            $this->assertContains($status, [400, 401, 403], "$method $path answered $status");
        }
        $this->assertSame(1, $this->database()->table('rosette_entries')->count());
        $this->assertSame(200, $this->get("/api/rosette-contests/$id")->getStatusCode());
    }
}
