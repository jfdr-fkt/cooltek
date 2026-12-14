<?php

namespace Database\Seeders;

use App\Enums\MediaKind;
use App\Enums\MediaPlacement;
use App\Models\MediaItem;
use App\Models\ServiceType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The online demo's own photos and videos. The free host forgets uploaded files at every restart, so
 * the ones to keep travel with the private extras bundle: docker-entrypoint.sh copies its site-media
 * folder to storage/app/site-media, and this seeder puts them back (files into the media folder, a row
 * for each). Only for the demo, and only while the site has no photos or videos yet.
 *
 * site-media/manifest.json:
 *   {"items": [{"placement": "gallery", "service_id": null, "kind": "photo", "alt": "…", "order": 1,
 *               "path": "2026/12/<32 letters>.webp", "thumb": "2026/12/<…>-sm.webp", "poster": null,
 *               "clip_start": null, "clip_end": null, "added": "2026-12-14 14:37:00"}]}
 * site-media/files/ holds the files under those same paths. "added" (when it was first uploaded) keeps
 * the "New" mark honest: without it, everything put back would look new after each restart.
 */
class SiteMediaSeeder extends Seeder
{
    public const FOLDER = 'site-media';

    /** Only names the upload code itself makes: nothing else is copied into the public media folder. */
    private const SAFE_PATH = '/^\d{4}\/\d{2}\/[A-Za-z0-9]{32}(-sm|-poster)?\.(webp|mp4|webm)$/';

    public function run(): void
    {
        if (app()->isProduction() && ! config('cooltek.demo.enabled')) {
            throw new RuntimeException('SiteMediaSeeder is only for the online demo.');
        }

        $folder = storage_path('app/'.self::FOLDER);
        $manifest = json_decode((string) @file_get_contents($folder.'/manifest.json'), true);

        if (! is_array($manifest) || ! is_array($manifest['items'] ?? null)) {
            $this->command?->info('No saved photos or videos.');

            return;
        }

        if (MediaItem::query()->exists()) {
            $this->command?->info('Photos and videos are already there; saved ones skipped.');

            return;
        }

        $adminId = User::query()->where('role', 'admin')->orderBy('user_id')->value('user_id');
        $serviceIds = ServiceType::query()->pluck('service_type_id')->all();
        $filledSlots = [];
        $added = 0;

        foreach ($manifest['items'] as $entry) {
            $placement = MediaPlacement::tryFrom((string) ($entry['placement'] ?? ''));
            $serviceId = $placement === MediaPlacement::Service ? ($entry['service_id'] ?? null) : null;
            $files = array_values(array_filter([$entry['path'] ?? null, $entry['thumb'] ?? null, $entry['poster'] ?? null]));
            $slot = $placement?->value.':'.$serviceId;

            if ($adminId === null || $placement === null || ($entry['path'] ?? null) === null
                || ($placement === MediaPlacement::Service && ! in_array($serviceId, $serviceIds, true))
                || ($placement->isSingle() && isset($filledSlots[$slot]))
                || ! $this->filesAreSafe($folder, $files)) {
                continue;
            }

            foreach ($files as $file) {
                Storage::disk(MediaItem::DISK)->put($file, (string) file_get_contents($folder.'/files/'.$file));
            }

            $video = ($entry['kind'] ?? '') === 'video';
            $size = $video ? false : @getimagesize($folder.'/files/'.$entry['path']);

            $item = new MediaItem(['alt_text' => mb_substr(trim((string) ($entry['alt'] ?? '')), 0, 150) ?: $placement->label()]);
            $item->placement = $placement;
            $item->service_type_id = $serviceId;
            $item->kind = $video ? MediaKind::Video : MediaKind::Image;
            $item->path = $entry['path'];
            $item->thumb_path = $video ? ($entry['poster'] ?? null) : ($entry['thumb'] ?? null);
            $item->width = $size ? $size[0] : null;
            $item->height = $size ? $size[1] : null;
            $item->clip_start = $video && is_numeric($entry['clip_start'] ?? null) ? (float) $entry['clip_start'] : null;
            $item->clip_end = $video && is_numeric($entry['clip_end'] ?? null) ? (float) $entry['clip_end'] : null;
            $item->sort_order = $placement === MediaPlacement::Gallery ? max(1, (int) ($entry['order'] ?? 1)) : 0;
            $item->is_visible = true;
            $item->uploaded_by = $adminId;
            $firstUploaded = is_string($entry['added'] ?? null) ? rescue(fn () => Carbon::parse($entry['added']), report: false) : null;
            if ($firstUploaded instanceof Carbon && $firstUploaded->isPast()) {
                $item->created_at = $firstUploaded;
            }
            $item->save();

            $filledSlots[$slot] = true;
            $added++;
        }

        $this->command?->info("Saved photos and videos put back: {$added}.");
    }

    /** @param  list<string>  $files */
    private function filesAreSafe(string $folder, array $files): bool
    {
        foreach ($files as $file) {
            if (! is_string($file) || ! preg_match(self::SAFE_PATH, $file) || ! is_file($folder.'/files/'.$file)) {
                return false;
            }
        }

        return true;
    }
}
