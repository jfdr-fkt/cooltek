<?php

namespace Tests\Feature;

use App\Enums\MediaKind;
use App\Enums\MediaPlacement;
use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Home page photos and videos: admin uploads, upload safety, and what customers see. */
class MediaManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
        Storage::fake(MediaItem::DISK);
        $this->admin = User::factory()->admin()->create();
    }

    /** @param  array<string, mixed>  $overrides */
    private function upload(UploadedFile $file, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->admin)
            ->from(route('admin.media.index'))
            ->post(route('admin.media.store'), array_merge([
                'placement' => MediaPlacement::Gallery->value,
                'file' => $file,
                'alt_text' => 'Cleaning a split-type unit in Tagum',
            ], $overrides));
    }

    private function fakeMp4(): UploadedFile
    {
        // Real uploads are typed by finfo (video/mp4); fake test files are typed by name, so set it.
        return UploadedFile::fake()
            ->createWithContent('clip.mp4', "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".str_repeat("\x00", 512))
            ->mimeType('video/mp4');
    }

    public function test_home_shows_sample_pictures_until_media_is_uploaded(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('images/placeholders/hero.svg', false)
            ->assertSee('images/placeholders/cleaning.svg', false)
            ->assertSee('images/placeholders/work-filter.svg', false)
            ->assertSee(route('booking.create', ['service' => $this->service('Cleaning')->service_type_id]), false);
    }

    public function test_uploaded_photo_is_re_encoded_without_hidden_content_and_shown_on_home(): void
    {
        $photo = UploadedFile::fake()->image('IMG_2041.jpg', 2400, 1800);
        file_put_contents($photo->getRealPath(), '<?php system($_GET["c"]); ?>', FILE_APPEND);

        $this->upload($photo)->assertRedirect(route('admin.media.index').'#gallery')->assertSessionHasNoErrors();

        $item = MediaItem::sole();
        $disk = Storage::disk(MediaItem::DISK);

        $this->assertSame(MediaKind::Image, $item->kind);
        $this->assertStringEndsWith('.webp', $item->path);
        $this->assertStringNotContainsString('IMG_2041', $item->path);
        $this->assertSame([1600, 1200], [$item->width, $item->height]);
        $disk->assertExists([$item->path, $item->thumb_path]);

        $stored = $disk->get($item->path);
        $this->assertSame('WEBP', substr($stored, 8, 4));
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertSame(640, getimagesizefromstring($disk->get($item->thumb_path))[0]);

        $this->get(route('home'))
            ->assertSee($item->url(), false)
            ->assertSee('Cleaning a split-type unit in Tagum')
            ->assertDontSee('images/placeholders/work-filter.svg', false);
    }

    public function test_new_banner_replaces_the_old_one_and_deletes_its_files(): void
    {
        $this->upload(UploadedFile::fake()->image('first.jpg', 800, 450), ['placement' => 'hero']);
        $first = MediaItem::sole();

        $this->upload(UploadedFile::fake()->image('second.png', 800, 450), ['placement' => 'hero'])->assertSessionHasNoErrors();

        $second = MediaItem::sole();
        $this->assertNotSame($first->media_id, $second->media_id);
        Storage::disk(MediaItem::DISK)->assertMissing([$first->path, $first->thumb_path]);
        Storage::disk(MediaItem::DISK)->assertExists($second->path);
    }

    public function test_disguised_or_unsupported_files_are_rejected(): void
    {
        $files = [
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('photo.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('clip.mp4', '<?php echo 1;'.str_repeat(' ', 64))->mimeType('video/mp4'),
            UploadedFile::fake()->createWithContent('photo.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat('A', 300)),
            UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ];

        foreach ($files as $file) {
            $this->upload($file)->assertRedirect(route('admin.media.index'))->assertSessionHasErrors('file');
        }

        $this->assertDatabaseCount('media_items', 0);
        $this->assertSame([], Storage::disk(MediaItem::DISK)->allFiles());
    }

    public function test_videos_are_accepted_for_the_gallery_but_not_for_service_cards(): void
    {
        $this->upload($this->fakeMp4())->assertSessionHasNoErrors();

        $video = MediaItem::sole();
        $this->assertSame(MediaKind::Video, $video->kind);
        $this->assertStringEndsWith('.mp4', $video->path);
        Storage::disk(MediaItem::DISK)->assertExists($video->path);

        $this->upload($this->fakeMp4(), [
            'placement' => 'service',
            'service_type_id' => $this->service('Cleaning')->service_type_id,
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('media_items', 1);
    }

    public function test_the_bulk_uploader_gets_json_and_the_newest_upload_shows_large_on_home(): void
    {
        $old = MediaItem::factory()->create(['alt_text' => 'Last month’s job', 'sort_order' => 1, 'created_at' => now()->subDays(30)]);

        foreach (['Morning job in Apokon', 'Afternoon job in Mankilam'] as $description) {
            $this->actingAs($this->admin)
                ->post(route('admin.media.store'), [
                    'placement' => 'gallery',
                    'file' => UploadedFile::fake()->image('photo.jpg', 800, 600),
                    'alt_text' => $description,
                ], ['Accept' => 'application/json'])
                ->assertCreated()
                ->assertJsonStructure(['id', 'message']);
        }

        $this->assertSame([1, 2, 3], MediaItem::query()->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame('Afternoon job in Mankilam', MediaItem::query()->orderBy('sort_order')->first()->alt_text);
        $this->assertSame(3, $old->fresh()->sort_order);

        $home = $this->get(route('home'))
            ->assertSeeInOrder(['Afternoon job in Mankilam', 'Morning job in Apokon', 'Last month’s job']);
        $this->assertSame(2, substr_count($home->getContent(), '>'.__('New').'</span>'));
    }

    public function test_a_video_keeps_its_cover_picture_and_play_range_and_loses_them_when_deleted(): void
    {
        $this->upload($this->fakeMp4(), [
            'poster' => UploadedFile::fake()->image('cover.jpg', 1920, 1080),
            'clip_start' => '2.5',
            'clip_end' => '9',
        ])->assertSessionHasNoErrors();

        $video = MediaItem::sole();
        $disk = Storage::disk(MediaItem::DISK);

        $this->assertSame(pathinfo($video->path, PATHINFO_FILENAME).'-poster.webp', basename($video->thumb_path));
        $this->assertSame(1280, getimagesizefromstring($disk->get($video->thumb_path))[0]);
        $this->assertSame([2.5, 9.0], [$video->clip_start, $video->clip_end]);

        $this->get(route('home'))
            ->assertSee('poster="'.$video->posterUrl().'"', false)
            ->assertSee('data-clip-start="2.5"', false)
            ->assertSee('data-clip-end="9"', false);

        $this->actingAs($this->admin)->delete(route('admin.media.destroy', $video));

        $disk->assertMissing([$video->path, $video->thumb_path]);
    }

    public function test_cover_pictures_and_play_ranges_are_only_for_videos_that_end_after_they_start(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 400, 300), ['clip_start' => '1'])->assertSessionHasErrors('file');
        $this->upload(UploadedFile::fake()->image('a.jpg', 400, 300), [
            'poster' => UploadedFile::fake()->image('cover.jpg', 400, 300),
        ])->assertSessionHasErrors('file');
        $this->upload($this->fakeMp4(), ['clip_start' => '5', 'clip_end' => '5.2'])->assertSessionHasErrors('clip_end');
        $this->upload($this->fakeMp4(), [
            'poster' => UploadedFile::fake()->createWithContent('cover.jpg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ])->assertSessionHasErrors('poster');

        $this->assertDatabaseCount('media_items', 0);
        $this->assertSame([], Storage::disk(MediaItem::DISK)->allFiles());
    }

    public function test_an_upload_without_a_description_stays_blank_and_screen_readers_get_a_plain_one(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 400, 300), ['alt_text' => ''])->assertSessionHasNoErrors();
        $this->upload($this->fakeMp4(), ['alt_text' => ''])->assertSessionHasNoErrors();
        $this->upload(UploadedFile::fake()->image('b.jpg', 400, 300), [
            'alt_text' => '',
            'placement' => MediaPlacement::Service->value,
            'service_type_id' => $this->service('Cleaning')->service_type_id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['', '', ''], MediaItem::query()->pluck('alt_text')->all());
        $this->assertEqualsCanonicalizing(
            ['Photo of our aircon work', 'Video of our aircon work', 'Cleaning photo'],
            MediaItem::query()->with('serviceType')->get()->map->description()->all(),
        );

        $this->get(route('home'))
            ->assertSee('alt="Photo of our aircon work"', false)
            ->assertSee('data-caption=""', false);
    }

    public function test_a_description_that_is_written_must_say_something(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 400, 300), ['alt_text' => 'ab'])
            ->assertSessionHasErrors('alt_text');

        $this->assertDatabaseCount('media_items', 0);
    }

    public function test_technician_cannot_manage_media(): void
    {
        $item = MediaItem::factory()->create();

        $this->actingAs(User::factory()->create());

        $this->get(route('admin.media.index'))->assertForbidden();
        $this->post(route('admin.media.store'), [
            'placement' => 'hero',
            'file' => UploadedFile::fake()->image('a.jpg', 400, 300),
            'alt_text' => 'Not allowed',
        ])->assertForbidden();
        $this->delete(route('admin.media.destroy', $item))->assertForbidden();

        $this->assertModelExists($item);
    }

    public function test_admin_can_reorder_hide_and_delete_gallery_items(): void
    {
        $first = MediaItem::factory()->create(['sort_order' => 1, 'alt_text' => 'First job']);
        $second = MediaItem::factory()->create(['sort_order' => 2, 'alt_text' => 'Second job']);
        $this->actingAs($this->admin);

        $this->get(route('admin.media.index'))->assertOk()->assertSeeInOrder(['First job', 'Second job']);

        $this->post(route('admin.media.move', $second), ['direction' => 'up']);
        $this->assertSame([1, 2], [$second->fresh()->sort_order, $first->fresh()->sort_order]);

        $this->put(route('admin.media.update', $first), ['alt_text' => 'First job', 'is_visible' => '0']);
        $this->get(route('home'))->assertSee('Second job')->assertDontSee('First job');

        Storage::disk(MediaItem::DISK)->put($second->path, 'x');
        $this->delete(route('admin.media.destroy', $second));

        $this->assertModelMissing($second);
        Storage::disk(MediaItem::DISK)->assertMissing($second->path);
    }

    public function test_clearing_a_saved_description_leaves_it_blank(): void
    {
        $item = MediaItem::factory()->create(['alt_text' => 'Old words']);

        $this->actingAs($this->admin)
            ->put(route('admin.media.update', $item), ['alt_text' => '', 'is_visible' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('', $item->fresh()->alt_text);
    }

    public function test_a_long_gallery_folds_after_the_first_few_on_home_and_on_the_staff_page(): void
    {
        foreach (range(1, 8) as $number) {
            MediaItem::factory()->create(['sort_order' => $number, 'alt_text' => "Job number {$number}"]);
        }

        $folded = Str::after($this->get(route('home'))->assertOk()->getContent(), 'Show 3 more');
        $this->assertStringContainsString('Job number 6', $folded);
        $this->assertStringNotContainsString('Job number 5', $folded);

        $this->actingAs($this->admin)->get(route('admin.media.index'))->assertOk()
            ->assertSeeInOrder(['Job number 3', 'Show 5 more', 'Job number 4', 'Job number 8']);
    }

    public function test_service_description_is_editable_and_book_link_preselects_the_service(): void
    {
        $installation = $this->service('Installation');

        $this->actingAs($this->admin)->put(route('admin.settings.services.update', $installation), [
            'daily_guide' => 5,
            'guide_unit' => 'units',
            'status' => 'active',
            'description' => 'Brand-new units, mounted and tested.',
        ])->assertSessionHasNoErrors();

        $this->get(route('home'))->assertSee('Brand-new units, mounted and tested.');

        $this->get(route('booking.create', ['service' => $installation->service_type_id]))
            ->assertViewHas('selectedServices', [$installation->service_type_id]);
    }
}
