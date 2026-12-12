<?php

namespace App\Enums;

/** Where a photo or video appears on the public home page. */
enum MediaPlacement: string
{
    /** The big banner at the top (one item). */
    case Hero = 'hero';

    /** The picture on a service card (one per service). */
    case Service = 'service';

    /** "Our work" gallery (many items, in order). */
    case Gallery = 'gallery';

    public function label(): string
    {
        return match ($this) {
            self::Hero => __('Top banner'),
            self::Service => __('Service photo'),
            self::Gallery => __('Our work'),
        };
    }

    /** Hero and service slots hold one item; uploading again replaces it. */
    public function isSingle(): bool
    {
        return $this !== self::Gallery;
    }
}
