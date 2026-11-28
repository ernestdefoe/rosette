<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use ErnestDefoe\Rosette\Access\Gate;
use ErnestDefoe\Rosette\Features;
use ErnestDefoe\Rosette\Rewards;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;

/** Forum attributes: permissions the actor's groups were already loaded for, settings, and flags. No query. */
class ForumFields
{
    public function __construct(
        private readonly Gate $gate,
        private readonly Features $features,
        private readonly ContestCount $count,
        private readonly Rewards $rewards,
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    /** @return list<Schema\Attribute> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('rosetteCanRun')->get(fn ($forum, Context $context): bool => $this->gate->canRun($context->getActor())),
            Schema\Boolean::make('rosetteCanManage')->get(fn ($forum, Context $context): bool => $context->getActor()->hasPermission('rosette.manage')),
            Schema\Boolean::make('rosetteCanAttachPrizes')->get(fn ($forum, Context $context): bool => $context->getActor()->hasPermission('rosette.prizes')),
            Schema\Boolean::make('rosetteNav')->get(fn (): bool => (bool) $this->settings->get('ernestdefoe-rosette.show_nav') && $this->count->published() > 0),
            // "Contests", or "Challenges" next to Shutter's photo contests.
            Schema\Str::make('rosetteLabel')->get(fn (): string => $this->features->shutter ? 'challenges' : 'contests'),
            Schema\Arr::make('rosetteSources')->get(fn (): array => array_keys(array_filter([
                'file' => $this->features->upload,
                'build' => $this->features->garage,
                'tags' => $this->features->tags,
                'badges' => $this->features->badges,
                'points' => $this->rewards->pointsAvailable(),
            ]))),
        ];
    }
}
