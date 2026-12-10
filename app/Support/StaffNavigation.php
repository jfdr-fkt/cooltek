<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The staff pages each role can reach, in one place: the phone's bottom tabs and "More" page and the
 * computer's sidebar all read this list, so a new page is added once. Pages whose route does not
 * exist yet are left out.
 *
 * @phpstan-type Item array{route: string, label: string, short: string, icon: string, match: list<string>, count?: int}
 * @phpstan-type Section array{title: string, items: list<Item>}
 */
final class StaffNavigation
{
    /**
     * @return array{tabs: list<Item>, sections: list<Section>}
     */
    public static function for(User $user, int $pendingRequests = 0): array
    {
        $account = ['title' => 'Account', 'items' => [
            self::item('alarms.edit', 'Job alarms on this phone', 'Job alarms', 'bell'),
            self::item('password.edit', 'Change password', 'Password', 'lock', ['password.*']),
        ]];

        if (! $user->isAdmin()) {
            return self::withoutMissingRoutes([
                'tabs' => [self::item('tech.jobs.index', 'My jobs', 'My jobs', 'clipboard', ['tech.jobs.*'])],
                'sections' => [$account],
            ]);
        }

        return self::withoutMissingRoutes([
            'tabs' => [
                self::item('admin.today', 'Today', 'Today', 'home'),
                self::item('admin.requests.index', 'Requests', 'Requests', 'inbox', ['admin.requests.*', 'admin.bookings.show']) + ['count' => $pendingRequests],
                self::item('admin.schedule', 'Schedule', 'Schedule', 'calendar'),
            ],
            'sections' => [
                ['title' => 'Bookings', 'items' => [
                    self::item('admin.bookings.create', 'New booking from a call or Messenger', 'New booking', 'plus'),
                    self::item('admin.followups.index', 'Follow-up calls', 'Follow-up calls', 'phone', ['admin.followups.*']),
                    self::item('tech.jobs.index', 'My assigned jobs', 'My jobs', 'clipboard', ['tech.jobs.*']),
                ]],
                ['title' => 'Shop', 'items' => [
                    self::item('admin.reports', 'Reports', 'Reports', 'chart', ['admin.reports*']),
                    self::item('admin.media.index', 'Photos & videos on the website', 'Photos & videos', 'image', ['admin.media.*']),
                    self::item('admin.flyer', 'QR code for flyers', 'Flyer QR code', 'qr'),
                    self::item('admin.stickers.index', 'QR stickers for aircons', 'Aircon stickers', 'aircon', ['admin.stickers.*']),
                    self::item('admin.import', 'Import old customer records', 'Import records', 'upload', ['admin.import*']),
                    self::item('admin.settings', 'Services, towns and booking days', 'Settings', 'sliders', ['admin.settings*']),
                    self::item('admin.staff.index', 'Staff accounts', 'Staff', 'users', ['admin.staff.*']),
                    self::item('admin.data-requests.index', 'Privacy requests', 'Privacy requests', 'shield', ['admin.data-requests.*']),
                    self::item('admin.activity', 'Activity log', 'Activity log', 'list'),
                ]],
                $account,
            ],
        ]);
    }

    /**
     * Route patterns of everything under "More" (the phone tab that holds the sections).
     *
     * @param  array{tabs: list<Item>, sections: list<Section>}  $navigation
     * @return list<string>
     */
    public static function morePatterns(array $navigation): array
    {
        $patterns = ['menu'];

        foreach ($navigation['sections'] as $section) {
            foreach ($section['items'] as $item) {
                $patterns = [...$patterns, ...$item['match']];
            }
        }

        return array_values(array_unique($patterns));
    }

    /**
     * @param  list<string>  $match
     * @return Item
     */
    private static function item(string $route, string $label, string $short, string $icon, array $match = []): array
    {
        return ['route' => $route, 'label' => $label, 'short' => $short, 'icon' => $icon, 'match' => $match ?: [$route]];
    }

    /**
     * @param  array{tabs: list<Item>, sections: list<Section>}  $navigation
     * @return array{tabs: list<Item>, sections: list<Section>}
     */
    private static function withoutMissingRoutes(array $navigation): array
    {
        $exists = fn (array $item): bool => Route::has($item['route']);

        $navigation['tabs'] = array_values(array_filter($navigation['tabs'], $exists));
        $navigation['sections'] = array_values(array_filter(array_map(
            fn (array $section): array => ['title' => $section['title'], 'items' => array_values(array_filter($section['items'], $exists))],
            $navigation['sections'],
        ), fn (array $section): bool => $section['items'] !== []));

        return $navigation;
    }
}
