<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

/** How many of a contest's entries a member is on: the ones they own and the teams they joined. */
final class Entries
{
    public static function taken(Contest $contest, int $userId): int
    {
        $ids = Entry::query()->where('contest_id', $contest->id)->select('id');

        return Entry::query()->where('contest_id', $contest->id)->where('user_id', $userId)->count()
            + EntryMember::query()->where('user_id', $userId)->where('status', EntryMember::ACCEPTED)->whereIn('entry_id', $ids)->count();
    }
}
