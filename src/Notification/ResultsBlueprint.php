<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Notification;

use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Notification\MailableInterface;
use Flarum\User\User;

/**
 * "You placed 2nd in Winter Jam" to the placed, "Results are in for Winter Jam" to everyone else who
 * entered. Alert and email, sent once results are final.
 */
class ResultsBlueprint implements AlertableInterface, BlueprintInterface, MailableInterface
{
    public function __construct(public readonly Discussion $discussion, public readonly int $contestId, public readonly ?int $place)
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
        return ['contest' => $this->contestId, 'place' => $this->place];
    }

    /** 🚨 Both views, or Flarum throws while sending, in the queue. */
    public function getEmailViews(): array
    {
        return ['text' => 'ernestdefoe-rosette::emails.plain.results', 'html' => 'ernestdefoe-rosette::emails.html.results'];
    }

    public function getEmailSubject(TranslatorInterface $translator): string
    {
        return $this->place !== null
            ? $translator->trans('ernestdefoe-rosette.email.results.placed_subject', ['{place}' => self::place($translator, $this->place), '{title}' => $this->discussion->title])
            : $translator->trans('ernestdefoe-rosette.email.results.subject', ['{title}' => $this->discussion->title]);
    }

    public static function place(TranslatorInterface $translator, int $place): string
    {
        return $translator->trans('ernestdefoe-rosette.email.place.'.min($place, 4), ['{n}' => $place]);
    }

    public static function getType(): string
    {
        return 'rosetteResults';
    }

    public static function getSubjectModel(): string
    {
        return Discussion::class;
    }
}
