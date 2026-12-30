<?php

namespace Database\Factories;

use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfoCardVariant>
 */
class InfoCardVariantFactory extends Factory
{
    protected $model = InfoCardVariant::class;

    public function definition(): array
    {
        return [
            'info_card_id'      => InfoCard::factory(),
            'language'          => 'nl',
            'draft_content'     => '<p>Fictieve voorbereiding: niet eten vanaf middernacht.</p>',
            'has_draft_changes' => true,
        ];
    }
}
