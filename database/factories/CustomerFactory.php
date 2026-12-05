<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\ServiceArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'area_id' => ServiceArea::query()->value('area_id') ?? ServiceArea::create(['area_name' => 'Tagum', 'servicing_covered' => true, 'status' => 'active'])->area_id,
            'full_name' => fake()->name(),
            'contact_number' => '09'.fake()->unique()->numerify('#########'),
            'address' => fake()->streetAddress(),
        ];
    }
}
