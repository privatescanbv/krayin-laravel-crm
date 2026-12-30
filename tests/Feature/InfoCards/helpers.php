<?php

/*
 * Shared helpers for the info card tests (ticket #282). Not a test file itself: required by each *Test.php here.
 */

use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\InfoCards\InfoCardService;
use Webkul\Contact\Models\Person;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductGroup;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

if (! function_exists('infoCardAdmin')) {
    function infoCardAdmin(): User
    {
        $role = Role::create(['name' => 'Fictieve beheerder '.uniqid(), 'permission_type' => 'all', 'permissions' => []]);

        return makeUser(['role_id' => $role->id, 'view_permission' => 'global', 'name' => 'Fictieve Beheerder']);
    }

    /**
     * @param  list<string>  $permissions
     */
    function infoCardUserWith(array $permissions): User
    {
        $role = Role::create(['name' => 'Fictieve rol '.uniqid(), 'permission_type' => 'custom', 'permissions' => $permissions]);

        return makeUser(['role_id' => $role->id, 'view_permission' => 'global']);
    }

    /**
     * A card with the given languages; each language gets a draft and, when published, one version.
     *
     * @param  array<string, bool>  $languages  language => published
     */
    function infoCardWith(string $name, array $languages = ['nl' => true], array $attributes = []): InfoCard
    {
        $card = InfoCard::factory()->create(['name' => $name] + $attributes);

        foreach ($languages as $language => $published) {
            $variant = InfoCardVariant::factory()->create([
                'info_card_id'  => $card->id,
                'language'      => $language,
                'draft_content' => "<p>Inhoud {$name} {$language}</p>",
            ]);

            if ($published) {
                app(InfoCardService::class)->publish($variant, null, infoCardPublisher());
            }
        }

        return $card->fresh();
    }

    function infoCardPublisher(): User
    {
        return User::where('name', 'Fictieve Beheerder')->first() ?? infoCardAdmin();
    }

    function publishInfoCard(InfoCard $card, string $language, string $content, ?bool $relevant = true): InfoCardVersion
    {
        $variant = InfoCardVariant::where('info_card_id', $card->id)->where('language', $language)->firstOrFail();
        app(InfoCardService::class)->saveDraft($variant, $content, infoCardPublisher());

        return app(InfoCardService::class)->publish($variant->fresh(), $relevant, infoCardPublisher());
    }

    /**
     * @param  list<array{0: Product, 1?: ?Person, 2?: string}>  $lines  product, person, status
     */
    function orderWithLines(array $lines): Order
    {
        $order = Order::factory()->create();

        foreach ($lines as $line) {
            OrderItem::factory()->create([
                'order_id'   => $order->id,
                'product_id' => $line[0]->id,
                'person_id'  => ($line[1] ?? null)?->id ?? Person::factory()->create(['preferred_language' => null])->id,
                'status'     => $line[2] ?? 'new',
            ]);
        }

        return $order;
    }

    /**
     * The test tree of the ticket: Beeldvormend onderzoek > MRI > MRI hoofd.
     *
     * @return array{root: ProductGroup, mri: ProductGroup, head: ProductGroup}
     */
    function imagingTree(): array
    {
        $root = ProductGroup::factory()->create(['name' => 'Beeldvormend onderzoek']);
        $mri = ProductGroup::factory()->withParent($root)->create(['name' => 'MRI']);
        $head = ProductGroup::factory()->withParent($mri)->create(['name' => 'MRI hoofd']);

        return ['root' => $root, 'mri' => $mri, 'head' => $head];
    }
}
