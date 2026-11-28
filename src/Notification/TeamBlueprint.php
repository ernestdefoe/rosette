<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Notification;

use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\User\User;

/** "Ana invited you to their team in Winter Jam." */
class TeamBlueprint implements AlertableInterface, BlueprintInterface
{
    public function __construct(public readonly Discussion $discussion, public readonly User $from, public readonly int $contestId)
    {
    }

    public function getSubject(): ?AbstractModel
    {
        return $this->discussion;
    }

    public function getFromUser(): ?User
    {
        return $this->from;
    }

    public function getData(): mixed
    {
        return ['contest' => $this->contestId];
    }

    public static function getType(): string
    {
        return 'rosetteTeam';
    }

    public static function getSubjectModel(): string
    {
        return Discussion::class;
    }
}
