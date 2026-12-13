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
        $account = ['title' => __('Account'), 'items' => [
            self::item('alarms.edit', __('Job alarms on this phone'), __('Job alarms'), 'bell'),
            self::item('password.edit', __('Change password'), __('Password'), 'lock', ['password.*']),
        ]];

        if (! $user->isAdmin()) {
            return self::withoutMissingRoutes([
                'tabs' => [self::item('tech.jobs.index', __('My jobs'), __('My jobs'), 'clipboard', ['tech.jobs.*'])],
                'sections' => [$account],
            ]);
        }

        return self::withoutMissingRoutes([
            'tabs' => [
                self::item('admin.today', __('Today'), __('Today'), 'home'),
                self::item('admin.requests.index', __('Requests'), __('Requests'), 'inbox', ['admin.requests.*', 'admin.bookings.show']) + ['count' => $pendingRequests],
                self::item('admin.schedule', __('Schedule'), __('Schedule'), 'calendar'),
            ],
            'sections' => [
                ['title' => __('Bookings'), 'items' => [
                    self::item('admin.bookings.create', __('New booking from a call or Messenger'), __('New booking'), 'plus'),
                    self::item('admin.followups.index', __('Follow-up calls'), __('Follow-up calls'), 'phone', ['admin.followups.*']),
                    self::item('tech.jobs.index', __('My assigned jobs'), __('My jobs'), 'clipboard', ['tech.jobs.*']),
                ]],
                ['title' => __('Shop'), 'items' => [
                    self::item('admin.customers.index', __('Customers and their aircons'), __('Customers'), 'user', ['admin.customers.*', 'admin.units.*']),
                    self::item('admin.reports', __('Reports'), __('Reports'), 'chart', ['admin.reports*']),
                    self::item('admin.media.index', __('Photos & videos on the website'), __('Photos & videos'), 'image', ['admin.media.*']),
                    self::item('admin.flyer', __('QR code for flyers'), __('Flyer QR code'), 'qr'),
                    self::item('admin.stickers.index', __('QR stickers for aircons'), __('Aircon stickers'), 'aircon', ['admin.stickers.*']),
                    self::item('admin.import', __('Import old customer records'), __('Import records'), 'upload', ['admin.import*']),
                    self::item('admin.settings', __('Services, towns and booking days'), __('Settings'), 'sliders', ['admin.settings*']),
                    self::item('admin.staff.index', __('Staff accounts'), __('Staff'), 'users', ['admin.staff.*']),
                    self::item('admin.data-requests.index', __('Privacy requests'), __('Privacy requests'), 'shield', ['admin.data-requests.*']),
                    self::item('admin.activity', __('Activity log'), __('Activity log'), 'list'),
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
