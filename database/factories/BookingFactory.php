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
        })->afterCreating(function (Booking $booking) {
            // Like every booking, it lists its services in booking_services: by default its one service.
            $booking->services()->attach($booking->service_type_id, ['units_count' => $booking->units_count]);
        });
    }

    /**
     * A visit with several services, e.g. [cleaningId => 3, installationId => 2].
     *
     * @param  array<int, int>  $services  service_type_id => units
     */
    public function withServices(array $services): static
    {
        ksort($services);

        return $this->state(fn () => ['service_type_id' => array_key_first($services), 'units_count' => array_sum($services)])
            ->afterCreating(fn (Booking $booking) => $booking->services()->sync(
                array_map(fn (int $units): array => ['units_count' => $units], $services),
            ));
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

    /** One technician, or a crew working the job together. */
    public function assignedTo(User ...$crew): static
    {
        return $this->afterCreating(fn (Booking $booking) => $booking->technicians()->attach(
            collect($crew)->mapWithKeys(fn (User $user): array => [$user->user_id => ['assigned_at' => now()]])->all(),
        ));
    }
}
