<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Enum\EntryType;
use ErnestDefoe\Rosette\Enum\Phase;
use ErnestDefoe\Rosette\Integration\BuildSource;
use ErnestDefoe\Rosette\Integration\FileSource;
use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;

/**
 * Entering, editing and moderating entries.
 *
 * - A member enters while submissions are open (or in the grace period, marked late), up to the contest's
 *   limit, counting entries they own and teams they joined. Slots are numbered and unique per member, so
 *   two racing requests can't both take the last one.
 * - Each type points at something the member may enter: their own discussion (in the contest's tag, if it
 *   has one), a web link (on an allowed site, if the contest lists any), their own FoF Upload file, or a
 *   Garage build they are on.
 * - Entries freeze when submissions close; after that only the organiser approves or disqualifies.
 */
class EntryWriter
{
    public function __construct(
        private readonly Gate $gate,
        private readonly TranslatorInterface $translator,
        private readonly FileSource $files,
        private readonly BuildSource $builds,
        private readonly Features $features,
    ) {
    }

    /** Fills in and checks a new entry before it is saved. */
    public function prepare(Entry $entry, User $actor, ?string $ipHash): void
    {
        $contest = $entry->contest;
        $refusal = $this->gate->enterRefusal($actor, $contest);
        if ($refusal !== null) {
            $this->fail('contest', 'refused.'.$refusal);
        }

        $entry->user_id = $actor->id;
        $entry->slot = $this->freeSlot($contest, $actor);
        $entry->late = $contest->phase() === Phase::Grace;
        $entry->approved_at = $contest->moderate_entries ? null : Carbon::now();
        $entry->ip_hash = $ipHash;

        if (! in_array($entry->type, $contest->entryTypes(), true)) {
            $this->fail('type', 'invalid.entry_type');
        }
        $this->checkTarget($entry, $actor);
    }

    /** Checks an edit by the entry's owner: only while submissions are open, and the target still valid. */
    public function edit(Entry $entry, User $actor): void
    {
        if (! $entry->contest->phase()->takesEntries()) {
            $this->fail('title', 'refused.frozen');
        }
        if ($entry->isDirty(['type', 'url', 'discussion_id', 'upload_id', 'build_id'])) {
            $this->checkTarget($entry, $actor);
        }
    }

    public function canEdit(User $actor, Entry $entry): bool
    {
        return ! $actor->isGuest() && $entry->user_id === $actor->id;
    }

    public function canModerate(User $actor, Entry $entry): bool
    {
        return $this->gate->canEdit($actor, $entry->contest);
    }

    /** Keeps the contest's live entry count right; it decides whether the sidebar link shows. */
    public function recount(Contest $contest): void
    {
        $contest->entry_count = $contest->entries()->whereNotNull('approved_at')->whereNull('disqualified_at')->count();
        $contest->save();
    }

    private function freeSlot(Contest $contest, User $actor): int
    {
        $owned = Ids::list(Entry::query()->where('contest_id', $contest->id)->where('user_id', $actor->id)->pluck('slot'));
        $joined = Entries::taken($contest, $actor->id) - count($owned);

        for ($slot = 1; $slot <= $contest->entries_per_member - $joined; $slot++) {
            if (! in_array($slot, $owned, true)) {
                return $slot;
            }
        }

        $this->fail('contest', 'refused.limit');
    }

    private function checkTarget(Entry $entry, User $actor): void
    {
        $contest = $entry->contest;
        match ($entry->type) {
            EntryType::Discussion => $this->checkDiscussion($entry, $actor, $contest),
            EntryType::Link => $this->checkLink($entry, $contest),
            EntryType::File => $this->checkFile($entry, $actor, $contest),
            EntryType::Build => $this->checkBuild($entry, $actor),
        };
        // Only the column for this kind of entry keeps a value.
        $entry->url = $entry->type === EntryType::Link ? $entry->url : null;
        $entry->discussion_id = $entry->type === EntryType::Discussion ? $entry->discussion_id : null;
        $entry->upload_id = $entry->type === EntryType::File ? $entry->upload_id : null;
        $entry->build_id = $entry->type === EntryType::Build ? $entry->build_id : null;
        if ($entry->source_url !== null && ! $this->isWebUrl($entry->source_url)) {
            $this->fail('sourceUrl', 'invalid.url');
        }
    }

    private function checkDiscussion(Entry $entry, User $actor, Contest $contest): void
    {
        $discussion = $entry->discussion_id === null ? null
            : Discussion::query()->whereVisibleTo($actor)->whereKey($entry->discussion_id)->first();
        // Hidden discussions are out: their author still sees them, the people rating them would not.
        if ($discussion === null || (int) $discussion->user_id !== $actor->id || $discussion->hidden_at !== null || (int) $discussion->id === $contest->discussion_id) {
            $this->fail('discussion', 'invalid.discussion');
        }
        if ($contest->entry_tag_id !== null && $this->features->tags && ! $this->inTag($discussion, $contest->entry_tag_id)) {
            $this->fail('discussion', 'invalid.discussion_tag');
        }
    }

    /** Tags' pivot table, read directly: the `tags` relation exists only while Tags is enabled. */
    private function inTag(Discussion $discussion, int $tagId): bool
    {
        return $discussion->newQuery()->getConnection()->table('discussion_tag')
            ->where('discussion_id', $discussion->id)->where('tag_id', $tagId)->exists();
    }

    private function checkLink(Entry $entry, Contest $contest): void
    {
        $url = (string) $entry->url;
        if (! $this->isWebUrl($url)) {
            $this->fail('url', 'invalid.url');
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowed = $contest->linkHosts();
        $ok = $allowed === [] || array_filter($allowed, fn (string $h): bool => $host === $h || str_ends_with($host, '.'.$h)) !== [];
        if (! $ok) {
            $this->fail('url', 'invalid.host');
        }
    }

    private function checkFile(Entry $entry, User $actor, Contest $contest): void
    {
        $refusal = $entry->upload_id === null ? 'not_yours' : $this->files->refusal($actor, $entry->upload_id, $contest->file_max_mb);
        if ($refusal !== null) {
            $this->fail('upload', 'invalid.file_'.$refusal);
        }
    }

    private function checkBuild(Entry $entry, User $actor): void
    {
        if ($entry->build_id === null || ! $this->builds->features($actor, $entry->build_id)) {
            $this->fail('build', 'invalid.build');
        }
    }

    private function isWebUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('~^https?://~i', $url) === 1;
    }

    private function fail(string $field, string $key): never
    {
        throw new ValidationException([$field => $this->translator->trans('ernestdefoe-rosette.api.'.$key)]);
    }
}
