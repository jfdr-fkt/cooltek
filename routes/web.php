<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AlarmController;
use App\Http\Controllers\AlarmSettingsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\Public;
use App\Http\Controllers\Tech\JobController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public pages (customers, no account)
|--------------------------------------------------------------------------
| Every POST here is rate limited; forms that create records also pass the bot trap.
*/

Route::get('/', Public\HomeController::class)->name('home');
// The language button on every page, customers and staff alike.
Route::post('/language', LanguageController::class)->middleware('throttle:language')->name('language.update');
Route::get('/book', [Public\BookingController::class, 'create'])->name('booking.create');
Route::post('/book', [Public\BookingController::class, 'store'])->middleware(['throttle:booking', 'bots'])->name('booking.store');
Route::get('/book/received', [Public\BookingController::class, 'received'])->name('booking.received');

Route::get('/track', [Public\TrackController::class, 'create'])->name('track.create');
Route::post('/track', [Public\TrackController::class, 'lookup'])->middleware('throttle:lookup')->name('track.lookup');
Route::get('/track/status', [Public\TrackController::class, 'show'])->name('track.show');
Route::post('/track/cancel', [Public\TrackController::class, 'cancel'])->middleware('throttle:lookup')->name('track.cancel');
Route::post('/track/done', [Public\TrackController::class, 'forget'])->name('track.forget');

// QR sticker on an aircon: the unit's record (no personal data) and "book it again".
Route::middleware(['throttle:sticker', 'nostore'])->group(function () {
    Route::get('/u/{code}', [Public\StickerController::class, 'show'])->where('code', '[A-Za-z0-9]{24}')->name('stickers.show');
    Route::post('/u/{code}/book', [Public\StickerController::class, 'book'])->where('code', '[A-Za-z0-9]{24}')->name('stickers.book');
    Route::post('/book/aircon/forget', [Public\StickerController::class, 'forget'])->name('stickers.forget');
});

Route::get('/privacy', [Public\PageController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [Public\PageController::class, 'terms'])->name('legal.terms');
Route::get('/refunds', [Public\PageController::class, 'refunds'])->name('legal.refunds');
Route::get('/cookies', [Public\PageController::class, 'cookies'])->name('legal.cookies');

Route::get('/privacy/request', [Public\DataRequestController::class, 'create'])->name('data-requests.create');
Route::post('/privacy/request', [Public\DataRequestController::class, 'store'])->middleware(['throttle:lookup', 'bots'])->name('data-requests.store');
Route::get('/privacy/request/received', [Public\DataRequestController::class, 'received'])->name('data-requests.received');

/*
|--------------------------------------------------------------------------
| Staff authentication
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/staff/login', [LoginController::class, 'create'])->name('login');
    Route::post('/staff/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware(['auth', 'nostore'])->group(function () {
    Route::post('/staff/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/staff/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/staff/password', [PasswordController::class, 'update'])->middleware('throttle:login')->name('password.update');
});

// Job alarms, for both roles: turn them on for this phone, and answer them (S8).
Route::middleware(['auth', 'role:technician,admin', 'password.changed', 'nostore'])->group(function () {
    Route::get('/staff/alarms', [AlarmSettingsController::class, 'edit'])->name('alarms.edit');
    Route::post('/staff/alarms/phone', [AlarmSettingsController::class, 'subscribe'])->middleware('throttle:alarms')->name('alarms.subscribe');
    Route::post('/staff/alarms/app', [AlarmSettingsController::class, 'registerApp'])->middleware('throttle:alarms')->name('alarms.app');
    Route::post('/staff/alarms/app/check-in', [AlarmSettingsController::class, 'checkIn'])->middleware('throttle:alarms')->name('alarms.check-in');
    Route::post('/staff/alarms/phone/remove', [AlarmSettingsController::class, 'unsubscribe'])->name('alarms.unsubscribe');
    Route::post('/staff/alarms/test', [AlarmSettingsController::class, 'test'])->middleware('throttle:alarms')->name('alarms.test');
    Route::get('/alarms/job/{booking}', [AlarmController::class, 'forJob'])->name('alarms.job');
    Route::get('/alarms/{reminder}', [AlarmController::class, 'show'])->name('alarms.show');
    Route::post('/alarms/{reminder}/answer', [AlarmController::class, 'answer'])->name('alarms.answer');
});

// "More" tab: account and less-used pages, for both roles.
Route::view('/staff/more', 'staff.menu')
    ->middleware(['auth', 'role:technician,admin', 'password.changed', 'nostore'])
    ->name('menu');

/*
|--------------------------------------------------------------------------
| Administrator
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin', 'password.changed', 'nostore'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', Admin\TodayController::class)->name('today');
        Route::get('/requests', [Admin\RequestController::class, 'index'])->name('requests.index');
        Route::get('/schedule', Admin\ScheduleController::class)->name('schedule');

        Route::get('/bookings/new', [Admin\BookingController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [Admin\BookingController::class, 'store'])->name('bookings.store');
        Route::get('/bookings/{booking}', [Admin\BookingController::class, 'show'])->name('bookings.show');
        Route::post('/bookings/{booking}/confirm', [Admin\BookingController::class, 'confirm'])->name('bookings.confirm');
        Route::post('/bookings/{booking}/reschedule', [Admin\BookingController::class, 'reschedule'])->name('bookings.reschedule');
        Route::post('/bookings/{booking}/assign', [Admin\BookingController::class, 'assign'])->name('bookings.assign');
        Route::post('/bookings/{booking}/waitlist', [Admin\BookingController::class, 'waitlist'])->name('bookings.waitlist');
        Route::post('/bookings/{booking}/decline', [Admin\BookingController::class, 'decline'])->name('bookings.decline');
        Route::post('/bookings/{booking}/cancel', [Admin\BookingController::class, 'cancel'])->name('bookings.cancel');
        Route::post('/bookings/{booking}/pin', [Admin\BookingController::class, 'pin'])->name('bookings.pin');
        Route::post('/bookings/{booking}/sticker', [Admin\StickerController::class, 'link'])->name('bookings.sticker');

        // Customer and unit records: find, correct, add an aircon, delete or remove personal data.
        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [Admin\CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/edit', [Admin\CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [Admin\CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [Admin\CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('/customers/{customer}/remove-personal-data', [Admin\CustomerController::class, 'removePersonalData'])->name('customers.remove-personal-data');
        Route::get('/customers/{customer}/aircons/new', [Admin\UnitController::class, 'create'])->name('units.create');
        Route::post('/customers/{customer}/aircons', [Admin\UnitController::class, 'store'])->name('units.store');
        Route::get('/aircons/{unit}/edit', [Admin\UnitController::class, 'edit'])->name('units.edit');
        Route::put('/aircons/{unit}', [Admin\UnitController::class, 'update'])->name('units.update');
        Route::delete('/aircons/{unit}', [Admin\UnitController::class, 'destroy'])->name('units.destroy');

        Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('settings');
        Route::put('/settings/services/{service}', [Admin\SettingsController::class, 'updateService'])->name('settings.services.update');
        Route::put('/settings/booking-days', [Admin\SettingsController::class, 'updateBookingDays'])->name('settings.booking-days.update');
        Route::post('/settings/areas', [Admin\SettingsController::class, 'storeArea'])->name('settings.areas.store');
        Route::put('/settings/areas/{area}', [Admin\SettingsController::class, 'updateArea'])->name('settings.areas.update');
        Route::post('/settings/days', [Admin\SettingsController::class, 'storeDayStatus'])->name('settings.days.store');
        Route::delete('/settings/days/{dayStatus}', [Admin\SettingsController::class, 'destroyDayStatus'])->name('settings.days.destroy');

        Route::get('/staff', [Admin\StaffController::class, 'index'])->name('staff.index');
        Route::post('/staff', [Admin\StaffController::class, 'store'])->name('staff.store');
        Route::post('/staff/{user}/toggle', [Admin\StaffController::class, 'toggle'])->name('staff.toggle');
        Route::post('/staff/{user}/reset-password', [Admin\StaffController::class, 'resetPassword'])->name('staff.reset');

        Route::get('/media', [Admin\MediaController::class, 'index'])->name('media.index');
        Route::post('/media', [Admin\MediaController::class, 'store'])->name('media.store');
        Route::put('/media/{media}', [Admin\MediaController::class, 'update'])->name('media.update');
        Route::post('/media/{media}/move', [Admin\MediaController::class, 'move'])->name('media.move');
        Route::delete('/media/{media}', [Admin\MediaController::class, 'destroy'])->name('media.destroy');

        Route::get('/activity', Admin\ActivityLogController::class)->name('activity');

        Route::get('/flyer', [Admin\FlyerController::class, 'show'])->name('flyer');
        Route::get('/flyer/qr.{format}', [Admin\FlyerController::class, 'download'])->whereIn('format', ['svg', 'png'])->name('flyer.download');

        Route::get('/import', [Admin\ImportController::class, 'index'])->name('import');
        Route::post('/import', [Admin\ImportController::class, 'upload'])->name('import.upload');
        Route::post('/import/save', [Admin\ImportController::class, 'save'])->name('import.save');
        Route::post('/import/cancel', [Admin\ImportController::class, 'cancel'])->name('import.cancel');
        Route::get('/import/template.csv', [Admin\ImportController::class, 'template'])->name('import.template');

        Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports');
        Route::get('/reports/jobs.csv', [Admin\ReportController::class, 'export'])->name('reports.export');

        Route::get('/follow-ups', [Admin\FollowupController::class, 'index'])->name('followups.index');
        Route::post('/follow-ups/{followup}', [Admin\FollowupController::class, 'update'])->name('followups.update');

        Route::get('/stickers', [Admin\StickerController::class, 'index'])->name('stickers.index');
        Route::post('/stickers', [Admin\StickerController::class, 'store'])->name('stickers.store');
        Route::get('/stickers/sheets/{sheet}', [Admin\StickerController::class, 'sheet'])->whereNumber('sheet')->name('stickers.sheet');
        Route::post('/stickers/sheets/{sheet}/turn-off', [Admin\StickerController::class, 'retireSheet'])->whereNumber('sheet')->name('stickers.sheet.retire');
        Route::post('/stickers/{sticker}/turn-off', [Admin\StickerController::class, 'retire'])->name('stickers.retire');

        Route::get('/privacy-requests', [Admin\DataRequestController::class, 'index'])->name('data-requests.index');
        Route::get('/privacy-requests/{dataRequest}', [Admin\DataRequestController::class, 'show'])->name('data-requests.show');
        Route::post('/privacy-requests/{dataRequest}/resolve', [Admin\DataRequestController::class, 'resolve'])->name('data-requests.resolve');
    });

/*
|--------------------------------------------------------------------------
| Assigned jobs (technicians; an administrator assigned to a job uses these too)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:technician,admin', 'password.changed', 'nostore'])
    ->prefix('jobs')
    ->name('tech.jobs.')
    ->group(function () {
        Route::get('/', [JobController::class, 'index'])->name('index');
        Route::get('/{booking}', [JobController::class, 'show'])->name('show');
        Route::post('/{booking}/start', [JobController::class, 'start'])->name('start');
        Route::post('/{booking}/report', [JobController::class, 'report'])->name('report');
        Route::post('/{booking}/cancel', [JobController::class, 'cancel'])->name('cancel');
    });
