<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Award;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\Enum\EntryType;
use ErnestDefoe\Rosette\Note;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\User\User;

/**
 * EntryResource's fields. The team writes the entry while entries are open; the organiser approves,
 * disqualifies and gives honorable mentions; results show once the contest has them (or to the
 * organiser, or to everyone with live counts on); and who is on the team stays hidden until results when
 * the contest hides entrants.
 */
trait EntryFields
{
    /** @return list<Schema\Attribute> */
    private function inputs(): array
    {
        $team = fn (Entry $e, Context $c): bool => $c->creating() || $this->writer->canEdit($c->getActor(), $e);
        $clean = fn (?string $v): ?string => $v === null || trim($v) === '' ? null : trim($v);

        return [
            Schema\Str::make('type')->requiredOnCreate()->writableOnCreate()->in(array_column(EntryType::cases(), 'value'))
                ->get(fn (Entry $e): string => $e->type->value)->set(fn (Entry $e, string $v) => $e->type = EntryType::from($v)),
            Schema\Str::make('title')->requiredOnCreate()->minLength(1)->maxLength(100)->writable($team)
                ->set(fn (Entry $e, string $v) => $e->title = trim($v)),
            Schema\Str::make('description')->nullable()->maxLength(500)->writable($team)->set(fn (Entry $e, ?string $v) => $e->description = $clean($v)),
            Schema\Str::make('url')->nullable()->maxLength(2000)->writable($team)->set(fn (Entry $e, ?string $v) => $e->url = $clean($v)),
            Schema\Str::make('sourceUrl')->nullable()->maxLength(2000)->writable($team)->set(fn (Entry $e, ?string $v) => $e->source_url = $clean($v)),
            Schema\Integer::make('discussionId')->nullable()->writable($team),
            Schema\Integer::make('uploadId')->nullable()->writable($team),
            Schema\Integer::make('buildId')->nullable()->writable($team),
            Schema\Arr::make('file')->nullable()->get(fn (Entry $e, Context $c) => $this->cards->file($e, $c->request)),
            Schema\Arr::make('build')->nullable()->get(fn (Entry $e, Context $c) => $this->cards->build($e, $c->getActor(), $c->request)),
            Schema\Str::make('coverUrl')->nullable()->get(fn (Entry $e): ?string => $this->covers->url($e->cover)),
            Schema\Boolean::make('late'),
            Schema\DateTime::make('createdAt')->property('created_at'),
        ];
    }

    /** @return list<Schema\Attribute> */
    private function moderation(): array
    {
        $organiser = fn (Entry $e, Context $c): bool => ! $c->creating() && $this->writer->canModerate($c->getActor(), $e);
        $teamOrOrganiser = fn (Entry $e, Context $c): bool => $this->onTeam($e, $c->getActor()) || $this->writer->canModerate($c->getActor(), $e);

        return [
            Schema\Boolean::make('approved')->writable($organiser)
                ->get(fn (Entry $e): bool => $e->approved_at !== null)
                ->set(fn (Entry $e, bool $v) => $e->approved_at = $v ? ($e->approved_at ?? Carbon::now()) : null),
            Schema\Boolean::make('disqualified')->writable($organiser)
                ->get(fn (Entry $e): bool => $e->disqualified_at !== null)
                ->set(fn (Entry $e, bool $v) => $e->disqualified_at = $v ? ($e->disqualified_at ?? Carbon::now()) : null),
            Schema\Str::make('disqualifyReason')->nullable()->maxLength(200)->writable($organiser)->visible($teamOrOrganiser),
            // An honorable mention, given by the organiser once results are out.
            Schema\Str::make('mention')->nullable()->maxLength(60)->writable(fn (Entry $e, Context $c): bool => $organiser($e, $c) && $e->contest->phase()->hasResults())
                ->get(fn (Entry $e): ?string => $e->awards->firstWhere('criterion_id', null)?->label)
                ->set(fn () => null)
                ->save(fn (Entry $e, ?string $v) => $this->cards->mention($e, $v)),
        ];
    }

    /** @return list<Schema\Attribute> */
    private function resultFields(): array
    {
        $shown = fn (Entry $e, Context $c): bool => $e->contest->phase()->hasResults() || $this->writer->canModerate($c->getActor(), $e);
        $counts = fn (Entry $e, Context $c): bool => $shown($e, $c) || $e->contest->live_counts;

        return [
            Schema\Integer::make('placement')->nullable()->visible($shown),
            Schema\Number::make('score')->nullable()->visible($shown)->get(fn (Entry $e): ?float => self::round($e->score)),
            Schema\Number::make('judgeScore')->nullable()->visible($shown)->get(fn (Entry $e): ?float => self::round($e->judge_score)),
            Schema\Number::make('communityScore')->nullable()->visible($shown)->get(fn (Entry $e): ?float => self::round($e->community_score)),
            Schema\Integer::make('raterCount')->visible($counts),
            Schema\Arr::make('criterionScores')->visible($shown)->get(fn (Entry $e): array => $e->criteria_scores ?? []),
            Schema\Arr::make('awards')->visible($shown)
                ->get(fn (Entry $e): array => $e->awards->whereNotNull('criterion_id')->map(fn (Award $a): int => (int) $a->criterion_id)->values()->all()),
            // Notes from raters, for the team once results are out (judges by name, the community unnamed).
            Schema\Arr::make('notes')
                ->visible(fn (Entry $e, Context $c): bool => $c->showing() && $e->contest->phase()->hasResults() && $this->onTeam($e, $c->getActor()))
                ->get(fn (Entry $e): array => Note::query()->where('entry_id', $e->id)->with('user')->orderBy('id')->get()
                    ->map(fn (Note $n): array => ['body' => $n->body, 'judge' => $n->is_judge, 'name' => $n->is_judge ? $n->user?->display_name : null])->all()),
        ];
    }

    /**
     * What the entry means to the person looking: read from relations loaded once for the whole page.
     *
     * @return list<Schema\Attribute>
     */
    private function forViewer(): array
    {
        return [
            Schema\Arr::make('myRating')->get(fn (Entry $e): array => $e->ratings->mapWithKeys(fn ($r): array => [$r->criterion_id => $r->value])->all()),
            Schema\Str::make('myNote')->nullable()->get(fn (Entry $e): ?string => $e->notes->first()?->body),
            Schema\Boolean::make('myVote')->get(fn (Entry $e): bool => $e->votes->isNotEmpty()),
            Schema\Boolean::make('opened')->get(fn (Entry $e): bool => $e->views->isNotEmpty()),
            Schema\Boolean::make('isMine')->get(fn (Entry $e, Context $c): bool => $this->onTeam($e, $c->getActor())),
            Schema\Str::make('rateRefusal')->nullable()
                ->get(fn (Entry $e, Context $c): ?string => $this->gate->entryRefusal($c->getActor(), $e, $e->views->isNotEmpty())),
            Schema\Boolean::make('canEdit')->get(fn (Entry $e, Context $c): bool => $this->writer->canEdit($c->getActor(), $e) && $e->contest->phase()->takesEntries()),
            Schema\Boolean::make('canModerate')->get(fn (Entry $e, Context $c): bool => $this->writer->canModerate($c->getActor(), $e)),
        ];
    }

    /** @return list<Schema\Relationship\ToOne|Schema\Relationship\ToMany> */
    private function relationships(): array
    {
        $named = fn (Entry $e, Context $c): bool => ! $this->hidden($e, $c->getActor());

        return [
            Schema\Relationship\ToOne::make('contest')->type('rosette-contests')->writableOnCreate()->requiredOnCreate()->includable(),
            Schema\Relationship\ToOne::make('user')->includable()->visible($named),
            Schema\Relationship\ToMany::make('members')->type('rosette-entry-members')->includable()->visible($named),
            Schema\Relationship\ToOne::make('discussion')->includable(),
        ];
    }

    /** Hidden until results when the contest hides entrants, except from the team and the organiser. */
    private function hidden(Entry $entry, User $actor): bool
    {
        return $entry->contest->hide_entrants && ! $entry->contest->phase()->hasResults()
            && ! $this->onTeam($entry, $actor) && ! $this->writer->canModerate($actor, $entry);
    }

    private function onTeam(Entry $entry, User $actor): bool
    {
        return ! $actor->isGuest() && in_array($actor->id, $entry->teamIds(), true);
    }

    private static function round(?float $value): ?float
    {
        return $value === null ? null : round($value, 2);
    }
}
