<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Storefront>
 */
class StorefrontFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Kriya '.Str::title(fake()->unique()->words(2, true));

        return [
            'user_id' => User::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 999999),
            'story' => fake()->paragraph(),
            'region_id' => Region::query()->value('id') ?? Region::create([
                'name' => 'Bandung Kota',
                'code' => 'BDG'.fake()->unique()->numberBetween(100, 99999),
            ])->id,
        ];
    }
}
