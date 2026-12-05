<?php

namespace Database\Factories;

use App\Enums\MediaKind;
use App\Enums\MediaPlacement;
use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Database rows only. Tests that need real files upload through MediaService.
 *
 * @extends Factory<MediaItem>
 */
class MediaItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $base = '2026/12/'.Str::random(32);

        return [
            'placement' => MediaPlacement::Gallery,
            'service_type_id' => null,
            'kind' => MediaKind::Image,
            'path' => $base.'.webp',
            'thumb_path' => $base.'-sm.webp',
            'width' => 1600,
            'height' => 1200,
            'alt_text' => fake()->sentence(4),
            'sort_order' => 1,
            'is_visible' => true,
            'uploaded_by' => User::factory()->admin(),
        ];
    }
}
