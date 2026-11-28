<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Notification\TeamBlueprint;
use ErnestDefoe\Rosette\Teams;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Notification\NotificationSyncer;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The `rosette-entry-members` type: team mates.
 *
 * POST   /api/rosette-entry-members        the entry's owner invites: relationships entry + user
 * PATCH  /api/rosette-entry-members/{id}   the invitee accepts: {"status": "accepted"}
 * DELETE /api/rosette-entry-members/{id}   the owner removes, or the member declines or leaves
 *
 * @extends AbstractDatabaseResource<EntryMember>
 */
class EntryMemberResource extends AbstractDatabaseResource
{
    public function __construct(private readonly Teams $teams, private readonly NotificationSyncer $notifications)
    {
    }

    public function type(): string
    {
        return 'rosette-entry-members';
    }

    public function model(): string
    {
        return EntryMember::class;
    }

    /** @param Builder<EntryMember> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Create::make()->authenticated()->can('rosette.enter')->defaultInclude(['user']),
            Endpoint\Update::make()->authenticated()->defaultInclude(['user']),
            Endpoint\Delete::make()->authenticated()->can('remove'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('status')->writableOnUpdate()->in([EntryMember::ACCEPTED])
                ->set(fn (EntryMember $m, string $v, Context $c) => $this->teams->accept($c->getActor(), $m)),
            Schema\Relationship\ToOne::make('entry')->type('rosette-entries')->writableOnCreate()->requiredOnCreate(),
            Schema\Relationship\ToOne::make('user')->type('users')->includable()->writableOnCreate()->requiredOnCreate(),
        ];
    }

    /** @param EntryMember $model */
    public function creating(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $invitee = $model->user;
        if ($invitee instanceof User) {
            $this->teams->invite($context->getActor(), $model, $invitee);
        }

        return $model;
    }

    /** @param EntryMember $model */
    public function created(object $model, BaseContext $context): ?object
    {
        /** @var Context $context */
        $discussion = $model->entry->contest->discussion;
        if ($discussion !== null && $model->user !== null) {
            $this->notifications->sync(new TeamBlueprint($discussion, $context->getActor(), $model->entry->contest_id), [$model->user]);
        }

        return $model;
    }
}
