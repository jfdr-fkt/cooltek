<?php

namespace App\Support;

/**
 * Messages that resources/js/app.js writes on the page (its t() calls), so the layouts can hand
 * the script their translations. English pages need none: the script shows its own text.
 * A test keeps this list and the script's t() calls the same.
 */
class ScriptText
{
    /** @var list<string> */
    public const STRINGS = [
        'Step :step of :total',
        'Full',
        'Closed',
        'Pick at least one service.',
        'We call or text to set the time',
        'Full: you will be put on the waiting list',
        'Not available',
        'Outside our towns we only do installation. Untick cleaning and repair, or pick your town.',
        'Hide',
        'Show',
        'Keep holding…',
        'Hold the button until it fills to confirm.',
        'View',
        'Silence',
        'One setting left.',
        ':count settings left.',
        'This phone also keeps your next job alarm, so it rings even when the internet is slow.',
        'This phone also keeps your next :count job alarms, so they ring even when the internet is slow.',
        'On an iPhone, tap Share, then Add to Home Screen. Open Cooltek Staff from there to turn on alarms.',
        'This browser cannot receive alarms. Use Chrome on Android, or Cooltek Staff from an iPhone Home Screen.',
        'Notifications are blocked for this site. Allow them in the browser settings, then come back.',
        'Alarms need permission to show notifications. Tap the button again and choose Allow.',
        'The server did not save this phone.',
        'Alarms could not be turned on: :reason',
        'Copied!',
        'Saved',
        'Could not save. Take a screenshot.',
        'Your booking code',
        'Saved :when',
        'Play video',
        'Pause video',
        'your town',
    ];

    /**
     * The translations for the current language, or none on English pages.
     *
     * @return array<string, string>
     */
    public static function translations(): array
    {
        if (app()->getLocale() === 'en') {
            return [];
        }

        return collect(self::STRINGS)->mapWithKeys(fn (string $text): array => [$text => __($text)])->all();
    }
}
