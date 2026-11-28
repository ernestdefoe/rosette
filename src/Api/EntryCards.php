<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette\Api;

use Carbon\Carbon;
use ErnestDefoe\Rosette\Award;
use ErnestDefoe\Rosette\Entry;
use ErnestDefoe\Rosette\Enum\EntryType;
use ErnestDefoe\Rosette\Integration\BuildSource;
use ErnestDefoe\Rosette\Integration\FileSource;
use Flarum\User\User;
use Psr\Http\Message\ServerRequestInterface;
use WeakMap;

/**
 * The FoF Upload file or Garage build an entry points at, as a small card.
 *
 * 🚨 Batched: each entry queues its id and returns a deferred value; the first one resolved loads every
 * queued file (or build) in one query, so a page of 24 entries costs one query per kind, not 24.
 */
class EntryCards
{
    /** @var WeakMap<ServerRequestInterface, array{files: array<int, true>, builds: array<int, true>, loaded: array<string, array<int, array<string, mixed>>>}> */
    private WeakMap $state;

    public function __construct(private readonly FileSource $files, private readonly BuildSource $builds)
    {
        $this->state = new WeakMap();
    }

    public function file(Entry $entry, ServerRequestInterface $request): ?\Closure
    {
        if ($entry->type !== EntryType::File || $entry->upload_id === null) {
            return null;
        }
        $this->queue($request, 'files', $entry->upload_id);

        return fn (): ?array => $this->card($request, 'files', (int) $entry->upload_id, fn (array $ids): array => $this->files->cards($ids));
    }

    public function build(Entry $entry, User $viewer, ServerRequestInterface $request): ?\Closure
    {
        if ($entry->type !== EntryType::Build || $entry->build_id === null) {
            return null;
        }
        $this->queue($request, 'builds', $entry->build_id);

        return fn (): ?array => $this->card($request, 'builds', (int) $entry->build_id, fn (array $ids): array => $this->builds->cards($viewer, $ids));
    }

    /** Gives, renames or (empty) removes an entry's honorable mention. */
    public function mention(Entry $entry, ?string $label): void
    {
        $label = trim((string) $label);
        $entry->getConnection()->transaction(function () use ($entry, $label): void {
            Award::query()->where('entry_id', $entry->id)->whereNull('criterion_id')->delete();
            if ($label !== '') {
                $award = new Award();
                $award->contest_id = $entry->contest_id;
                $award->entry_id = $entry->id;
                $award->label = mb_substr($label, 0, 60);
                $award->created_at = Carbon::now();
                $award->save();
            }
        });
        $entry->unsetRelation('awards');
    }

    /** @param 'files'|'builds' $kind */
    private function queue(ServerRequestInterface $request, string $kind, int $id): void
    {
        $state = $this->state[$request] ?? ['files' => [], 'builds' => [], 'loaded' => ['files' => [], 'builds' => []]];
        $state[$kind][$id] = true;
        $this->state[$request] = $state;
    }

    /**
     * @param 'files'|'builds' $kind
     * @param \Closure(list<int>): array<int, array<string, mixed>> $load
     * @return array<string, mixed>|null
     */
    private function card(ServerRequestInterface $request, string $kind, int $id, \Closure $load): ?array
    {
        $state = $this->state[$request];
        $missing = array_keys(array_diff_key($state[$kind], $state['loaded'][$kind]));
        if ($missing !== []) {
            $found = $load($missing);
            foreach ($missing as $m) {
                $state['loaded'][$kind][$m] = $found[$m] ?? [];
            }
            $this->state[$request] = $state;
        }

        $card = $state['loaded'][$kind][$id] ?? [];

        return $card === [] ? null : $card;
    }
}
