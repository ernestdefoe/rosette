<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Job;

use Flarum\Discussion\Discussion;
use Flarum\User\Guest;
use Flarum\User\User;

/**
 * Who of these members may see the contest's discussion. 🚨 Emails name the discussion, and core
 * doesn't filter email recipients by visibility the way it filters the alert list.
 *
 * One query when guests can see it (the usual case); one per member otherwise, inside a queued job.
 */
class Audience
{
    /**
     * @param iterable<User> $users
     * @return list<User>
     */
    public static function filter(Discussion $discussion, iterable $users): array
    {
        $public = Discussion::query()->whereVisibleTo(new Guest())->whereKey($discussion->id)->exists();
        $out = [];
        foreach ($users as $user) {
            if ($public || Discussion::query()->whereVisibleTo($user)->whereKey($discussion->id)->exists()) {
                $out[] = $user;
            }
        }

        return $out;
    }
}
