<?php

namespace App\Services;

use App\Enums\MediaKind;
use App\Enums\MediaPlacement;
use App\Models\MediaItem;
use App\Models\ServiceType;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Home page photos and videos.
 *
 * Upload safety:
 *  - The stored file name is random; nothing from the uploaded name is used.
 *  - Photos are decoded and re-encoded to WebP with GD. This removes hidden data
 *    (EXIF, including the GPS location phone cameras add) and anything appended to
 *    the file, so a disguised file cannot survive. Large photos are scaled down and a
 *    small copy is made for phones.
 *  - Videos (MP4/WebM) cannot be re-encoded without extra server software, so their
 *    content type is checked twice: by finfo (validation) and by the file signature here.
 *    A video's cover picture is a photo like any other: decoded and re-encoded.
 *  - New "Our work" items go to the top: the newest work is what visitors see first.
 */
class MediaService
{
    /** Video cover pictures: wide enough for the gallery's full-width video on a computer. */
    private const POSTER_WIDTH = 1280;

    /**
     * Save an upload. Top-banner and service slots hold one item, so a new upload
     * replaces the old one (and its files). A video may bring its cover picture and
     * the part of it that plays (seconds).
     */
    public function store(
        UploadedFile $file,
        MediaPlacement $placement,
        ?ServiceType $service,
        ?string $altText,
        User $admin,
        ?UploadedFile $poster = null,
        ?float $clipStart = null,
        ?float $clipEnd = null,
    ): MediaItem {
        $kind = str_starts_with((string) $file->getMimeType(), 'video/') ? MediaKind::Video : MediaKind::Image;
        $altText = filled($altText) ? $altText : $this->plainDescription($kind, $placement, $service);
        $saved = $kind === MediaKind::Image ? $this->saveImage($file) : $this->saveVideo($file);

        if ($kind === MediaKind::Video && $poster) {
            try {
                $saved['thumb_path'] = $this->savePoster($poster, dirname($saved['path']).'/'.pathinfo($saved['path'], PATHINFO_FILENAME));
            } catch (Throwable $e) {
                $this->deleteFiles([$saved['path']]);

                throw $e;
            }
        }

        $clip = $kind === MediaKind::Video ? [$clipStart ?: null, $clipEnd] : [null, null];

        try {
            [$item, $replaced] = DB::transaction(function () use ($placement, $service, $kind, $saved, $clip, $altText, $admin) {
                $replaced = $placement->isSingle()
                    ? MediaItem::query()->where('placement', $placement)->where('service_type_id', $service?->service_type_id)->lockForUpdate()->get()
                    : collect();

                $item = new MediaItem(['alt_text' => $altText]);
                $item->placement = $placement;
                $item->service_type_id = $service?->service_type_id;
                $item->kind = $kind;
                $item->path = $saved['path'];
                $item->thumb_path = $saved['thumb_path'];
                $item->width = $saved['width'];
                $item->height = $saved['height'];
                [$item->clip_start, $item->clip_end] = $clip;
                $item->sort_order = 0;

                // Newest first: the others move one place down, the new one takes the top.
                if ($placement === MediaPlacement::Gallery) {
                    MediaItem::query()->where('placement', $placement)->lockForUpdate()->get(['media_id']);
                    MediaItem::query()->where('placement', $placement)->increment('sort_order');
                    $item->sort_order = 1;
                }
                $item->is_visible = true;
                $item->uploaded_by = $admin->user_id;
                $item->save();

                $replaced->each->delete();

                ActivityLogger::log('media.uploaded', 'media', $item->media_id, null, [
                    'placement' => $placement,
                    'kind' => $kind,
                    'service_type_id' => $service?->service_type_id,
                    'replaced' => $replaced->pluck('media_id')->all(),
                ], $admin);

                return [$item, $replaced];
            });
        } catch (Throwable $e) {
            $this->deleteFiles([$saved['path'], $saved['thumb_path']]);

            throw $e;
        }

        // Old files are removed only after the database change is committed.
        $replaced->each(fn (MediaItem $old) => $this->deleteFiles([$old->path, $old->thumb_path]));

        return $item;
    }

    public function delete(MediaItem $item, User $admin): void
    {
        DB::transaction(function () use ($item, $admin) {
            $item->delete();
            ActivityLogger::log('media.deleted', 'media', $item->media_id, ['placement' => $item->placement, 'kind' => $item->kind], null, $admin);
        });

        $this->deleteFiles([$item->path, $item->thumb_path]);
    }

    /** Move a gallery item one place up (-1) or down (+1). */
    public function move(MediaItem $item, int $direction): void
    {
        DB::transaction(function () use ($item, $direction) {
            $items = MediaItem::query()->placedIn($item->placement)->lockForUpdate()->get()->values();
            $index = $items->search(fn (MediaItem $m) => $m->media_id === $item->media_id);
            $target = $index + $direction;

            if ($index === false || $target < 0 || $target >= $items->count()) {
                return;
            }

            // Renumber everything so the order is always 1, 2, 3...
            $ordered = $items->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];

            foreach ($ordered as $position => $media) {
                if ($media->sort_order !== $position + 1) {
                    $media->sort_order = $position + 1;
                    $media->save();
                }
            }
        });
    }

    /**
     * @return array{path: string, thumb_path: string, width: int, height: int}
     */
    /** What a photo or video says to screen readers when the uploader wrote no description. */
    private function plainDescription(MediaKind $kind, MediaPlacement $placement, ?ServiceType $service): string
    {
        if ($placement === MediaPlacement::Service && $service) {
            return __(':service photo', ['service' => $service->type_name]);
        }

        return $kind === MediaKind::Video ? __('Video of our aircon work') : __('Photo of our aircon work');
    }

    private function saveImage(UploadedFile $file): array
    {
        return $this->withPhoto($file, 'file', function (GdImage $image): array {
            $full = $this->scaleToWidth($image, (int) config('cooltek.media.image_width'));
            $thumb = $this->scaleToWidth($image, (int) config('cooltek.media.thumb_width'));

            $base = now()->format('Y/m').'/'.Str::random(32);
            $paths = ['path' => $base.'.webp', 'thumb_path' => $base.'-sm.webp'];

            Storage::disk(MediaItem::DISK)->put($paths['path'], $this->encodeWebp($full));
            Storage::disk(MediaItem::DISK)->put($paths['thumb_path'], $this->encodeWebp($thumb));

            return $paths + ['width' => imagesx($full), 'height' => imagesy($full)];
        });
    }

    /** A video's cover picture, saved next to the video ("…-poster.webp"). Returns its path. */
    private function savePoster(UploadedFile $file, string $base): string
    {
        return $this->withPhoto($file, 'poster', function (GdImage $image) use ($base): string {
            $path = $base.'-poster.webp';
            Storage::disk(MediaItem::DISK)->put($path, $this->encodeWebp($this->scaleToWidth($image, self::POSTER_WIDTH)));

            return $path;
        });
    }

    /**
     * Decode an uploaded photo (only real JPG, PNG or WebP of a sensible size) and hand it to $use.
     * Errors are reported on the form field $field.
     *
     * @template T
     *
     * @param  callable(GdImage): T  $use
     * @return T
     */
    private function withPhoto(UploadedFile $file, string $field, callable $use): mixed
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);

        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages([$field => __('That file is not a JPG, PNG or WebP photo.')]);
        }

        if ((int) config('cooltek.media.max_image_pixels') < $info[0] * $info[1]) {
            throw ValidationException::withMessages([$field => __('That photo is too large. Please use a normal phone photo.')]);
        }

        // Decoding a big phone photo needs more memory than a normal page.
        $previousLimit = ini_get('memory_limit');
        ini_set('memory_limit', '384M');

        try {
            $image = @imagecreatefromstring($bytes);

            if (! $image instanceof GdImage) {
                throw ValidationException::withMessages([$field => __('That photo could not be read. Please try another one.')]);
            }

            if ($info[2] === IMAGETYPE_JPEG) {
                $image = $this->applyExifOrientation($image, $file->getRealPath());
            }

            return $use($image);
        } finally {
            ini_set('memory_limit', (string) $previousLimit);
        }
    }

    /**
     * @return array{path: string, thumb_path: null, width: null, height: null}
     */
    private function saveVideo(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        $head = (string) fread($handle, 12);
        fclose($handle);

        $extension = match (true) {
            substr($head, 4, 4) === 'ftyp' => 'mp4',            // ISO media (MP4)
            str_starts_with($head, "\x1A\x45\xDF\xA3") => 'webm', // Matroska / WebM
            default => throw ValidationException::withMessages(['file' => __('That file is not an MP4 or WebM video.')]),
        };

        $path = Storage::disk(MediaItem::DISK)->putFileAs(now()->format('Y/m'), $file, Str::random(32).'.'.$extension);

        return ['path' => $path, 'thumb_path' => null, 'width' => null, 'height' => null];
    }

    /** Phone cameras save photos sideways and record the rotation in EXIF; apply it before EXIF is dropped. */
    private function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        $rotated = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function scaleToWidth(GdImage $image, int $maxWidth): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $newWidth = min($width, $maxWidth);
        $newHeight = max(1, (int) round($height * $newWidth / $width));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    private function encodeWebp(GdImage $image): string
    {
        ob_start();
        imagewebp($image, null, 80);

        return (string) ob_get_clean();
    }

    /** @param  array<int, ?string>  $paths */
    private function deleteFiles(array $paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths !== []) {
            Storage::disk(MediaItem::DISK)->delete($paths);
        }
    }
}
