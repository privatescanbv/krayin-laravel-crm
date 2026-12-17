<?php

namespace Database\Factories;

use App\Models\PatientMessageCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class PatientMessageCategoryFactory extends Factory
{
    protected $model = PatientMessageCategory::class;

    public function definition(): array
    {
        return [
            'name'       => 'Test '.$this->faker->unique()->words(2, true),
            'is_active'  => true,
            'sort_order' => 0,
        ];
    }
}
