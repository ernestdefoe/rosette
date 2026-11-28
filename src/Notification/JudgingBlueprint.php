<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Notification;

use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\User\User;

/**
 * "Judging is open in Winter Jam." To entrants, and to judges ("Your scores are wanted…").
 * The subject is the contest's discussion, so core keeps the alert from anyone who can't see it.
 */
class JudgingBlueprint implements AlertableInterface, BlueprintInterface
{
    public function __construct(public readonly Discussion $discussion, public readonly int $contestId, public readonly bool $judge)
    {
    }

    public function getSubject(): ?AbstractModel
    {
        return $this->discussion;
    }

    public function getFromUser(): ?User
    {
        return null;
    }

    public function getData(): mixed
    {
        return ['contest' => $this->contestId, 'judge' => $this->judge];
    }

    public static function getType(): string
    {
        return 'rosetteJudging';
    }

    public static function getSubjectModel(): string
    {
        return Discussion::class;
    }
}
