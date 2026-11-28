<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Notification\TeamBlueprint;
use Flarum\Http\RequestUtil;
use Flarum\Notification\Notification;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Team invitations send an alert, so they are limited: ten in ten minutes per member (managers exempt).
 * Without it, inviting, removing and inviting again could flood someone's alerts.
 */
class Throttle
{
    public function __invoke(ServerRequestInterface $request): ?bool
    {
        if ($request->getAttribute('routeName') !== 'rosette-entry-members.create') {
            return null;
        }
        $actor = RequestUtil::getActor($request);
        if ($actor->isGuest() || $actor->hasPermission('rosette.manage')) {
            return null;
        }

        // Counted from the alerts sent, not the team rows: a removed invitation leaves no row, its alert stays.
        return Notification::query()
            ->where('type', TeamBlueprint::getType())
            ->where('from_user_id', $actor->id)
            ->where('created_at', '>', Carbon::now()->subMinutes(10))
            ->count() >= 10;
    }
}
