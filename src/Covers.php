<?php

declare(strict_types=1);

namespace ErnestDefoe\Rosette;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory;
use Intervention\Image\ImageManager;
use Psr\Http\Message\UploadedFileInterface;

/**
 * An entry's cover picture, from untrusted bytes to one image we wrote.
 *
 * 🚨 Nothing the upload claims is believed: the type is read from the bytes, only JPEG, PNG and WebP are
 * accepted (no SVG, no GIF, nothing scriptable), and the pixels are decoded and encoded again, so what is
 * served carries no metadata and no payload. A pixel ceiling is checked before decoding. Files are named
 * by a hash of what we wrote, so no part of a path comes from the uploader.
 */
class Covers
{
    public const DISK = 'ernestdefoe-rosette';

    private const MAX_BYTES = 8 * 1024 * 1024;

    // Decoding costs about width × height × 4 bytes: 24 MP is ~100 MB, inside a usual PHP memory limit.
    private const MAX_PIXELS = 24_000_000;

    private const ACCEPT = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(
        private readonly ImageManager $images,
        private readonly Factory $filesystems,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** Stores the upload as a 1280 × 720 WebP and returns its name. */
    public function store(mixed $file): string
    {
        $bytes = $this->bytes($file);
        $encoded = (string) $this->images->read($bytes)->cover(1280, 720)->toWebp(quality: 80);
        if ($encoded === '') {
            $this->fail('unreadable');
        }

        $name = 'covers/'.substr(hash('sha256', $encoded), 0, 40).'.webp';
        $this->disk()->put($name, $encoded);

        return $name;
    }

    public function url(?string $name): ?string
    {
        return $name !== null && $name !== '' ? $this->disk()->url($name) : null;
    }

    /** Deletes a cover no other entry uses (the same picture uploaded twice has one file). */
    public function forget(?string $name): void
    {
        if ($name !== null && $name !== '' && ! Entry::query()->where('cover', $name)->exists()) {
            $this->disk()->delete($name);
        }
    }

    /** A contest is going: its entries' covers go first, while the rows that name them still exist. */
    public function forgetContest(int $contestId): void
    {
        $covers = Ids::strings(Entry::query()->where('contest_id', $contestId)->whereNotNull('cover')->distinct()->pluck('cover'));
        Entry::query()->where('contest_id', $contestId)->update(['cover' => null]);
        // One query for the files another entry still uses (the same picture entered twice has one file).
        $shared = Ids::strings(Entry::query()->whereIn('cover', $covers)->distinct()->pluck('cover'));
        $this->disk()->delete(array_values(array_diff($covers, $shared)));
    }

    private function bytes(mixed $file): string
    {
        if (! $file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $this->fail('missing');
        }
        if ((int) $file->getSize() > self::MAX_BYTES) {
            $this->fail('too_big');
        }

        $bytes = (string) $file->getStream();
        $info = getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], self::ACCEPT, true)) {
            $this->fail('type');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            $this->fail('too_big');
        }

        return $bytes;
    }

    private function disk(): Cloud
    {
        /** @var Cloud */
        return $this->filesystems->disk(self::DISK);
    }

    private function fail(string $reason): never
    {
        throw new ValidationException(['cover' => $this->translator->trans('ernestdefoe-rosette.api.cover.'.$reason)]);
    }
}
