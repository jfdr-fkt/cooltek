<?php

namespace App\Services;

use App\Models\AcUnit;
use App\Models\UnitSticker;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * QR stickers for aircon units. The shop prints sheets; after a job the technician sticks one on
 * the unit and types its printed code, which puts it on that unit. Every recorded unit also gets a
 * code for the customer's status page, so a customer without a sticker can still save it.
 */
class StickerService
{
    /**
     * A new sheet of stickers to print; returns its number. Refused while many printed stickers
     * are still unused, so sheets are not made by mistake again and again.
     */
    public function makeSheet(User $admin): int
    {
        $perSheet = (int) config('cooltek.stickers.per_sheet');
        $unused = UnitSticker::query()->active()->whereNull('unit_id')->whereNotNull('batch_no')->count();

        if ($unused + $perSheet > (int) config('cooltek.stickers.max_unused')) {
            throw ValidationException::withMessages([
                'sheet' => __(':count printed stickers are still unused. Use those first, or turn off the unused ones of a lost sheet.', ['count' => $unused]),
            ]);
        }

        return DB::transaction(function () use ($admin, $perSheet) {
            $sheet = (int) UnitSticker::query()->lockForUpdate()->max('batch_no') + 1;

            for ($i = 0; $i < $perSheet; $i++) {
                UnitSticker::issue(batchNo: $sheet);
            }

            ActivityLogger::log('stickers.sheet_made', 'stickers', $sheet, null, ['stickers' => $perSheet], $admin);

            return $sheet;
        });
    }

    /**
     * Put the sticker with this printed code on the unit. Linking it to the same unit again is
     * fine; a sticker on another unit, turned off, or unknown is refused (error on sticker_code).
     */
    public function link(string $shortCode, AcUnit $unit, User $staff): UnitSticker
    {
        return DB::transaction(function () use ($shortCode, $unit, $staff) {
            $sticker = UnitSticker::query()
                ->where('short_code', UnitSticker::normalizeShortCode($shortCode))
                ->lockForUpdate()
                ->first();

            $problem = match (true) {
                $sticker === null => __('No sticker has this code. Check the letters printed under the QR.'),
                ! $sticker->isActive() => __('This sticker was turned off. Use another one.'),
                $sticker->unit_id !== null && (int) $sticker->unit_id !== $unit->unit_id => __('This sticker is already on another aircon. Use another one.'),
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['sticker_code' => $problem]);
            }

            if ($sticker->unit_id === null) {
                $sticker->unit_id = $unit->unit_id;
                $sticker->linked_at = now();
                $sticker->save();

                ActivityLogger::log('sticker.linked', 'stickers', $sticker->sticker_id, null, [
                    'short_code' => $sticker->short_code,
                    'unit_id' => $unit->unit_id,
                ], $staff);
            }

            return $sticker;
        });
    }

    /** The unit's newest working code, made now if it has none (shown on the customer's status page). */
    public function ensureCode(AcUnit $unit): UnitSticker
    {
        return $unit->stickers()->active()->latest('sticker_id')->first() ?? UnitSticker::issue($unit);
    }

    /** Turn a code off (lost sticker, unit sold or moved): scanning it shows "not found" from now on. */
    public function retire(UnitSticker $sticker, User $admin): void
    {
        if (! $sticker->isActive()) {
            return;
        }

        $sticker->retired_at = now();
        $sticker->save();

        ActivityLogger::log('sticker.turned_off', 'stickers', $sticker->sticker_id, null, [
            'short_code' => $sticker->short_code,
            'unit_id' => $sticker->unit_id,
        ], $admin);
    }

    /** Turn off a sheet's stickers that are not on a unit yet (the sheet was lost or spoiled). */
    public function retireUnused(int $sheet, User $admin): int
    {
        $count = UnitSticker::query()->active()->where('batch_no', $sheet)->whereNull('unit_id')->update(['retired_at' => now()]);

        if ($count > 0) {
            ActivityLogger::log('stickers.sheet_turned_off', 'stickers', $sheet, null, ['stickers' => $count], $admin);
        }

        return $count;
    }
}
