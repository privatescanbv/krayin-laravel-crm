<?php

namespace Database\Factories;

use App\Enums\InfoCardTemplate;
use App\Models\InfoCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfoCard>
 */
class InfoCardFactory extends Factory
{
    protected $model = InfoCard::class;

    public function definition(): array
    {
        return [
            'name'        => 'Infokaart '.$this->faker->unique()->numberBetween(1000, 99999),
            'description' => 'Fictieve omschrijving',
            'template'    => InfoCardTemplate::PRIVATESCAN,
        ];
    }

    public function herniapoli(): static
    {
        return $this->state(['template' => InfoCardTemplate::HERNIAPOLI]);
    }
}
