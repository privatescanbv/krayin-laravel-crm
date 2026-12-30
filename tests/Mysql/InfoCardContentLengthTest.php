<?php

use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use App\Services\InfoCards\InfoCardService;
use Database\Seeders\TestSeeder;
use Tests\MysqlTestCase;
use Webkul\User\Models\User;

uses(MysqlTestCase::class);

/*
 * SQLite has no column lengths. On MySQL a text column silently cut off the encrypted content of a long info card,
 * which then could not be read back. See PrivatescanSalesConcurrencyTest for the command.
 */
test('info card content of the maximum length survives saving and publishing', function () {
    $this->seed(TestSeeder::class);
    $user = User::query()->firstOrFail();
    $variant = InfoCardVariant::factory()->create(['info_card_id' => InfoCard::factory()->create()->id, 'language' => 'nl']);
    // Four bytes per character: the longest a string of the accepted 200.000 characters can get.
    $content = '<p>'.str_repeat('😀', 199_993).'</p>';

    app(InfoCardService::class)->saveDraft($variant, $content, $user);
    $version = app(InfoCardService::class)->publish($variant->fresh(), null, $user);

    expect($variant->fresh()->draft_content === $content)->toBeTrue()
        ->and($version->fresh()->content === $content)->toBeTrue();
});
