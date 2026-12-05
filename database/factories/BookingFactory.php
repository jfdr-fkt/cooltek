<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\ReferenceCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $customer = Customer::factory()->create();

        return [
            'customer_id' => $customer->customer_id,
            'service_type_id' => ServiceType::query()->where('type_name', 'Cleaning')->value('service_type_id'),
            'area_id' => $customer->area_id,
            'source' => 'link',
            'service_address' => fake()->streetAddress(),
            'preferred_date' => CarbonImmutable::tomorrow(),
            'units_count' => 1,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Booking $booking) {
            $booking->status ??= BookingStatus::Pending;
            $booking->reference_code ??= ReferenceCode::generate('CT', fn ($c) => Booking::where('reference_code', $c)->exists());
        });
    }

    public function status(BookingStatus $status): static
    {
        return $this->afterMaking(fn (Booking $booking) => $booking->status = $status);
    }

    /** Confirmed for a date (counts toward the busy level). */
    public function scheduledOn(CarbonImmutable $date, string $time = '09:00', BookingStatus $status = BookingStatus::Confirmed): static
    {
        return $this->state(fn () => ['preferred_date' => $date, 'scheduled_date' => $date, 'scheduled_time' => $time])
            ->status($status);
    }

    public function assignedTo(User $user): static
    {
        return $this->afterCreating(fn (Booking $booking) => $booking->technicians()->attach($user->user_id, ['assigned_at' => now()]));
    }
}
