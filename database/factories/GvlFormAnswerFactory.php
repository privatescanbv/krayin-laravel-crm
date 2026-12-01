<?php

namespace Database\Factories;

use App\Enums\FormType;
use App\Models\GvlFormAnswer;
use Illuminate\Database\Eloquent\Factories\Factory;

class GvlFormAnswerFactory extends Factory
{
    protected $model = GvlFormAnswer::class;

    public function definition(): array
    {
        return [
            'gvl_form_id' => (string) $this->faker->unique()->numberBetween(1, 1000000),
            'form_type'   => FormType::PrivateScan,
            'answers'     => ['step2_rookt' => 'nee'],
            'fetched_at'  => now(),
        ];
    }
}
