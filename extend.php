<?php

declare(strict_types=1);

/*
 * Rosette: contests and game jams for Flarum.
 *
 * A contest is a discussion (Access\ScopeContestVisibility). Members enter a discussion, a link, a FoF
 * Upload file or a Garage build (EntryWriter); judges and the community score them on weighted criteria
 * (Ballot, Scoring\Scorer); results are written when judging closes and made final after a review window
 * (Results, rosette:tick). Every read and write goes through the JSON:API resources in Api\.
 *
 * 🚨 String literals only below, never one of our class constants read at load time: it would autoload
 * during boot and fatal every request while a deploy swaps composer's autoload map.
 */

use ErnestDefoe\Rosette\Access;
use ErnestDefoe\Rosette\Api;
use ErnestDefoe\Rosette\Console\TickCommand;
use ErnestDefoe\Rosette\Contest;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\EntryMember;
use ErnestDefoe\Rosette\Event\ContestFinalized;
use ErnestDefoe\Rosette\Extend\Feature;
use ErnestDefoe\Rosette\Integration;
use ErnestDefoe\Rosette\Listener\ForgetCovers;
use ErnestDefoe\Rosette\Listener\QueueFinalWork;
use ErnestDefoe\Rosette\Listener\RefreshCounts;
use ErnestDefoe\Rosette\Notification;
use ErnestDefoe\Rosette\RosetteServiceProvider;
use ErnestDefoe\Rosette\Search;
use ErnestDefoe\Rosette\Throttle;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\ForumResource;
use Flarum\Discussion\Event\Deleted as DiscussionDeleted;
use Flarum\Discussion\Event\Deleting as DiscussionDeleting;
use Flarum\Extend;
use Flarum\Foundation\Paths;
use Flarum\Http\UrlGenerator;
use Flarum\Search\Database\DatabaseSearchDriver;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        // The contest page, the entry and rating sheets and the organiser's form are chunks in here.
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/rosette', 'rosette.contests')
        ->route('/rosette/{id:\d+}', 'rosette.contest')
        ->route('/u/{username}/contests', 'user.rosette'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\View())
        ->namespace('ernestdefoe-rosette', __DIR__.'/views'),

    (new Extend\Filesystem())
        ->disk('ernestdefoe-rosette', fn (Paths $paths, UrlGenerator $url): array => [
            'root' => "$paths->public/assets/rosette",
            'url' => $url->to('forum')->path('assets/rosette'),
            'visibility' => 'public',
        ]),

    new Extend\ApiResource(Api\ContestResource::class),
    new Extend\ApiResource(Api\EntryResource::class),
    new Extend\ApiResource(Api\CriterionResource::class),
    new Extend\ApiResource(Api\EntryMemberResource::class),

    (new Extend\ApiResource(DiscussionResource::class))
        ->fields(Api\DiscussionFields::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(Api\ForumFields::class),

    (new Extend\ModelVisibility(Contest::class))
        ->scope(Access\ScopeContestVisibility::class),
    (new Extend\ModelVisibility(Entry::class))
        ->scope(Access\ScopeEntryVisibility::class),
    (new Extend\ModelVisibility(EntryMember::class))
        ->scope(Access\ScopeMemberVisibility::class),

    (new Extend\Policy())
        ->modelPolicy(Contest::class, Access\ContestPolicy::class)
        ->modelPolicy(Entry::class, Access\EntryPolicy::class)
        ->modelPolicy(EntryMember::class, Access\MemberPolicy::class),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(Entry::class, Search\EntrySearcher::class)
        ->addFilter(Search\EntrySearcher::class, Search\Filter\ContestFilter::class)
        ->addFilter(Search\EntrySearcher::class, Search\Filter\UserFilter::class)
        ->addFilter(Search\EntrySearcher::class, Search\Filter\OrderFilter::class),

    (new Extend\ServiceProvider())
        ->register(RosetteServiceProvider::class),

    (new Extend\Notification())
        ->type(Notification\JudgingBlueprint::class, ['alert'])
        ->type(Notification\ResultsBlueprint::class, ['alert', 'email'])
        ->type(Notification\TeamBlueprint::class, ['alert']),

    (new Extend\Event())
        ->listen(ContestFinalized::class, QueueFinalWork::class)
        ->listen(DiscussionDeleting::class, ForgetCovers::class)
        ->listen(DiscussionDeleted::class, RefreshCounts::class),

    (new Extend\ThrottleApi())
        ->set('rosette-invites', Throttle::class),

    (new Extend\Console())
        ->command(TickCommand::class)
        ->schedule(TickCommand::class, function (ScheduledEvent $event): void {
            $event->everyFiveMinutes()->withoutOverlapping();
        }),

    (new Extend\Settings())
        ->default('ernestdefoe-rosette.show_nav', true)
        ->default('ernestdefoe-rosette.contest_count', 0)
        ->default('ernestdefoe-rosette.published_count', 0),

    // Other extensions, each wired in only while it is enabled. Nothing else checks what's installed.
    (new Extend\Conditional())
        ->whenExtensionEnabled('fof-upload', fn (): array => [
            new Feature('upload'),
            (new Extend\ServiceProvider())->register(Integration\UploadProvider::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-garage', fn (): array => [
            new Feature('garage'),
            (new Extend\ServiceProvider())->register(Integration\GarageProvider::class),
        ])
        ->whenExtensionEnabled('ernestdefoe-trust-levels', fn (): array => [
            (new Extend\ServiceProvider())->register(Integration\TrustLevels\Provider::class),
        ])
        ->whenExtensionEnabled('fof-badges', fn (): array => [
            new Feature('badges'),
            (new Extend\ServiceProvider())->register(Integration\Badges\Provider::class),
            // 🚨 FoF Badges has no listener of its own for other extensions' events, so Rosette asks its evaluator.
            (new Extend\Event())->listen(ContestFinalized::class, Integration\Badges\QueueBadges::class),
        ])
        ->whenExtensionEnabled('fof-gamification', fn (): array => [
            (new Extend\ServiceProvider())->register(Integration\Gamification\Provider::class),
        ])
        ->whenExtensionEnabled('flarum-tags', fn (): array => [new Feature('tags')])
        ->whenExtensionEnabled('ernestdefoe-shutter', fn (): array => [new Feature('shutter')]),
];
