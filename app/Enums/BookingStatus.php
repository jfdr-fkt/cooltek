<?php

namespace App\Enums;

/**
 * Booking statuses from Table 5.3 of the proposal.
 *
 * The allowed transitions are defined here so that no controller can move a
 * booking into a state that skips the approval workflow.
 */
enum BookingStatus: string
{
    case Pending = 'pending';
    case Waitlisted = 'waitlisted';
    case Confirmed = 'confirmed';
    case Scheduled = 'scheduled';
    case Delayed = 'delayed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Waitlisted => __('Waiting list'),
            self::Confirmed => __('Confirmed'),
            self::Scheduled => __('Scheduled'),
            self::Delayed => __('Delayed'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
            self::Declined => __('Declined'),
        };
    }

    /** Short explanation shown to the customer on the tracking page. */
    public function customerMessage(): string
    {
        return match ($this) {
            self::Pending => __('We received your request. The shop will confirm the date and time by call or Messenger.'),
            self::Waitlisted => __('The day you picked is full. Your request is on the waiting list in the order it arrived. The shop will offer you the next open date.'),
            self::Confirmed => __('Your booking is confirmed. A technician will be assigned soon.'),
            self::Scheduled => __('A technician is assigned to your booking.'),
            self::Delayed => __('Your booking was moved to a new time. The shop will tell you the new time.'),
            self::InProgress => __('The technician is working on your unit.'),
            self::Completed => __('The job is done. Your 3-month shop warranty has started.'),
            self::Cancelled => __('This booking was cancelled. No fee applies.'),
            self::Declined => __('The shop could not accept this request. Please call or message the shop for help.'),
        };
    }

    /** Tailwind classes for the status badge (text and background meet WCAG AA contrast). */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-100 text-amber-900',
            self::Waitlisted => 'bg-orange-100 text-orange-900',
            self::Confirmed => 'bg-sky-100 text-sky-900',
            self::Scheduled => 'bg-indigo-100 text-indigo-900',
            self::Delayed => 'bg-rose-100 text-rose-900',
            self::InProgress => 'bg-yellow-100 text-yellow-900',
            self::Completed => 'bg-emerald-100 text-emerald-900',
            self::Cancelled, self::Declined => 'bg-slate-200 text-slate-800',
        };
    }

    /** Statuses that take up a place on the schedule (they count towards a day's daily guide). */
    public static function occupying(): array
    {
        return [self::Confirmed, self::Scheduled, self::Delayed, self::InProgress, self::Completed];
    }

    /** Statuses that appear on a day's agenda. */
    public static function onAgenda(): array
    {
        return [self::Confirmed, self::Scheduled, self::Delayed, self::InProgress, self::Completed];
    }

    /** Statuses that still need work by the team. */
    public static function open(): array
    {
        return [self::Confirmed, self::Scheduled, self::Delayed, self::InProgress];
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::Declined], true);
    }

    public function canTransitionTo(self $next): bool
    {
        $allowed = match ($this) {
            self::Pending => [self::Confirmed, self::Scheduled, self::Waitlisted, self::Declined, self::Cancelled],
            self::Waitlisted => [self::Confirmed, self::Scheduled, self::Declined, self::Cancelled],
            self::Confirmed => [self::Scheduled, self::Delayed, self::Cancelled],
            self::Scheduled => [self::Scheduled, self::Confirmed, self::Delayed, self::InProgress, self::Cancelled],
            self::Delayed => [self::Scheduled, self::Confirmed, self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled, self::Declined => [],
        };

        return in_array($next, $allowed, true);
    }

    /** The customer may cancel without a fee until the technician starts. */
    public function customerCanCancel(): bool
    {
        return in_array($this, [self::Pending, self::Waitlisted, self::Confirmed, self::Scheduled, self::Delayed], true);
    }

    /** Step number for the customer progress bar (1-4), or null when the booking ended early. */
    public function progressStep(): ?int
    {
        return match ($this) {
            self::Pending, self::Waitlisted => 1,
            self::Confirmed, self::Delayed => 2,
            self::Scheduled => 2,
            self::InProgress => 3,
            self::Completed => 4,
            self::Cancelled, self::Declined => null,
        };
    }
}
