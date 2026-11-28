<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Integration\Badges;

use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use Flarum\User\User;
use FoF\Badges\Trigger\MetricInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * FoF Badges triggers: contests won, podium finishes, and entries in contests with final results. All
 * three count entries the member is on (owner or team mate). Entries are counted once results are final,
 * so a badge never names who made an entry a contest is still hiding.
 */
class Metric implements MetricInterface
{
    /** @param 'wins'|'podiums'|'entries' $kind */
    public function __construct(private readonly string $kind)
    {
    }

    public function getType(): string
    {
        return 'rosette_'.$this->kind;
    }

    public function getTranslationKey(): string
    {
        return 'ernestdefoe-rosette.admin.badges.'.$this->kind;
    }

    public function getEventTriggers(): array
    {
        // Provider evaluates each member itself when results are final; FoF's own listener has no one to ask.
        return [ContestFinalized::class => fn (): ?User => null];
    }

    public function getValue(User $user, array $config = []): int
    {
        $query = Entry::query()->whereNull('rosette_entries.disqualified_at')
            ->whereHas('contest', fn (Builder $c) => $c->whereNotNull('rosette_contests.final_at'))
            ->where(fn (Builder $q) => $q->where('rosette_entries.user_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('user_id', $user->id)->where('status', EntryMember::ACCEPTED)));

        return match ($this->kind) {
            'wins' => $query->where('rosette_entries.placement', 1)->count(),
            'podiums' => $query->whereBetween('rosette_entries.placement', [1, 3])->count(),
            default => $query->count(),
        };
    }

    public function isBoolean(): bool
    {
        return false;
    }

    public function getConfigFields(): array
    {
        return [];
    }

    public function getExtensionDependencies(): array
    {
        return ['ernestdefoe/rosette'];
    }
}
