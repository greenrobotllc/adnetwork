<?php

namespace Database\Factories;

use App\Models\Site;
use App\Models\Widget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Widget>
 */
class WidgetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'site_id' => Site::factory(),
            'user_id' => fn (array $attributes) => Site::find($attributes['site_id'])->user_id,
            'name' => fake()->words(2, true).' banner',
            'status' => 'approved',
        ];
    }

    public function rewarded(int $amount = 50, string $type = 'coins'): static
    {
        return $this->state(fn () => [
            'format' => Widget::FORMAT_REWARDED,
            'name' => 'Rewarded unit',
            'reward_type' => $type,
            'reward_amount' => $amount,
        ]);
    }
}
