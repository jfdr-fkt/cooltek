<?php

namespace Tests\Feature;

use App\Enums\MediaKind;
use App\Enums\MediaPlacement;
use App\Models\MediaItem;
use App\Models\User;
use Database\Seeders\SiteMediaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** The online demo puts its saved photos and videos back after each restart of the free host. */
class SiteMediaSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/cooltek-storage-'.Str::random(8);
        $this->app->useStoragePath($this->storage);
        Storage::fake(MediaItem::DISK);
        $this->seedReferenceData();
        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, string>  $files
     */
    private function saveBundle(array $items, array $files): void
    {
        $folder = storage_path('app/'.SiteMediaSeeder::FOLDER);

        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname($folder.'/files/'.$path));
            File::put($folder.'/files/'.$path, $content);
        }

        File::put($folder.'/manifest.json', json_encode(['items' => $items]));
    }

    private function webp(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }

    public function test_saved_photos_and_videos_are_put_back_and_unsafe_entries_are_skipped(): void
    {
        $photo = '2026/12/'.Str::random(32);
        $video = '2026/12/'.Str::random(32);
        $banner = '2026/12/'.Str::random(32);
        $other = '2026/12/'.Str::random(32);

        $this->saveBundle([
            ['placement' => 'gallery', 'kind' => 'photo', 'alt' => 'Cleaning in Visayan Village', 'order' => 2,
                'path' => $photo.'.webp', 'thumb' => $photo.'-sm.webp', 'added' => now()->subDays(20)->format('Y-m-d H:i:s')],
            ['placement' => 'gallery', 'kind' => 'video', 'alt' => 'Washing the coils', 'order' => 1,
                'path' => $video.'.mp4', 'poster' => $video.'-poster.webp', 'clip_start' => 2.5, 'clip_end' => 9],
            ['placement' => 'hero', 'kind' => 'photo', 'alt' => 'Our team', 'path' => $banner.'.webp', 'thumb' => $banner.'-sm.webp'],
            ['placement' => 'hero', 'kind' => 'photo', 'alt' => 'A second banner', 'path' => $other.'.webp'],
            ['placement' => 'gallery', 'kind' => 'photo', 'alt' => 'Escape', 'path' => '../../.env'],
            ['placement' => 'gallery', 'kind' => 'photo', 'alt' => 'Script', 'path' => '2026/12/'.Str::random(32).'.php'],
            ['placement' => 'gallery', 'kind' => 'photo', 'alt' => 'Missing file', 'path' => '2026/12/'.Str::random(32).'.webp'],
            ['placement' => 'service', 'service_id' => 999, 'kind' => 'photo', 'alt' => 'Unknown service', 'path' => $other.'.webp'],
        ], [
            $photo.'.webp' => $this->webp(160, 120),
            $photo.'-sm.webp' => $this->webp(64, 48),
            $video.'.mp4' => "\x00\x00\x00\x20ftypisom".str_repeat("\x00", 64),
            $video.'-poster.webp' => $this->webp(160, 90),
            $banner.'.webp' => $this->webp(160, 120),
            $banner.'-sm.webp' => $this->webp(64, 48),
            $other.'.webp' => $this->webp(160, 120),
        ]);

        $this->seed(SiteMediaSeeder::class);

        $this->assertSame(['Washing the coils', 'Cleaning in Visayan Village'],
            MediaItem::query()->where('placement', MediaPlacement::Gallery)->orderBy('sort_order')->pluck('alt_text')->all());
        $this->assertSame('Our team', MediaItem::query()->where('placement', MediaPlacement::Hero)->sole()->alt_text);
        $this->assertSame(3, MediaItem::query()->where('uploaded_by', $this->admin->user_id)->count());

        $clip = MediaItem::query()->where('kind', MediaKind::Video)->sole();
        $this->assertSame([$video.'-poster.webp', 2.5, 9.0], [$clip->thumb_path, $clip->clip_start, $clip->clip_end]);
        $saved = MediaItem::query()->where('path', $photo.'.webp')->sole();
        $this->assertSame([$photo.'-sm.webp', 160, 120], [$saved->thumb_path, $saved->width, $saved->height]);
        $this->assertFalse($saved->isNew());
        $this->assertTrue($clip->isNew());

        Storage::disk(MediaItem::DISK)->assertExists([$photo.'.webp', $photo.'-sm.webp', $video.'.mp4', $video.'-poster.webp', $banner.'.webp']);
        Storage::disk(MediaItem::DISK)->assertMissing($other.'.webp');
        $this->assertCount(6, Storage::disk(MediaItem::DISK)->allFiles());
    }

    public function test_saved_media_is_skipped_when_the_site_already_has_photos(): void
    {
        $path = '2026/12/'.Str::random(32).'.webp';
        $this->saveBundle([['placement' => 'gallery', 'kind' => 'photo', 'alt' => 'Saved', 'path' => $path]], [$path => $this->webp(40, 30)]);
        MediaItem::factory()->create(['alt_text' => 'Uploaded after the restart']);

        $this->seed(SiteMediaSeeder::class);

        $this->assertSame('Uploaded after the restart', MediaItem::sole()->alt_text);
        Storage::disk(MediaItem::DISK)->assertMissing($path);
    }

    public function test_a_real_production_site_refuses_to_run_it(): void
    {
        $this->app['env'] = 'production';
        config(['cooltek.demo.enabled' => false]);

        $this->expectException(RuntimeException::class);
        (new SiteMediaSeeder)->run();
    }
}
