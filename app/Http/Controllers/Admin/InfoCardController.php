<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InfoCardTemplate;
use App\Enums\PreferredLanguage;
use App\Http\Requests\Admin\InfoCards\InfoCardPublishRequest;
use App\Http\Requests\Admin\InfoCards\InfoCardRequest;
use App\Http\Requests\Admin\InfoCards\InfoCardVariantRequest;
use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Services\InfoCards\InfoCardRenderer;
use App\Services\InfoCards\InfoCardService;
use App\Services\InfoCards\InfoCardUnreadableException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductGroup;
use Webkul\User\Models\User;

/**
 * Info cards in the CRM (ticket #282): overview, create/edit, languages, publish, history, preview and pdf. Access per
 * route through the ACL keys info_cards(.view|.create|.edit|.publish).
 */
class InfoCardController extends Controller
{
    public function __construct(
        private readonly InfoCardService $infoCards,
        private readonly InfoCardRenderer $renderer,
    ) {}

    public function index(): View
    {
        $cards = InfoCard::query()
            ->with(['variants.latestVersion', 'products:id,name', 'productGroups:id,name'])
            ->orderBy('name')
            ->get();

        return view('adminc.info_cards.index', ['cards' => $cards]);
    }

    public function create(): View
    {
        return view('adminc.info_cards.form', ['card' => null] + $this->formOptions());
    }

    public function store(InfoCardRequest $request): RedirectResponse
    {
        $card = $this->infoCards->create($request->validated(), $this->actor());

        return redirect()
            ->route('admin.info_cards.show', $card->id)
            ->with('success', 'Infokaart opgeslagen als concept.');
    }

    public function show(int $id): View
    {
        $card = InfoCard::query()
            ->with(['variants.versions.variant', 'variants.latestVersion', 'variants.updater', 'variants.creator', 'products', 'productGroups', 'creator', 'updater'])
            ->findOrFail($id);

        return view('adminc.info_cards.show', [
            'card'             => $card,
            'missingLanguages' => $this->missingLanguages($card),
        ]);
    }

    public function edit(int $id): View
    {
        $card = InfoCard::query()->with(['products:id', 'productGroups:id'])->findOrFail($id);

        return view('adminc.info_cards.form', ['card' => $card] + $this->formOptions());
    }

    public function update(InfoCardRequest $request, int $id): RedirectResponse
    {
        $this->infoCards->update(InfoCard::findOrFail($id), $request->validated(), $this->actor());

        return redirect()->route('admin.info_cards.show', $id)->with('success', 'Infokaart bijgewerkt.');
    }

    public function storeVariant(InfoCardVariantRequest $request, int $id): RedirectResponse
    {
        $card = InfoCard::findOrFail($id);

        try {
            $variant = $this->infoCards->addVariant($card, $request->validated('language'), $request->validated('content'), $this->actor());
        } catch (ValidationException $e) {
            return $this->backWithErrors($request, $e);
        }

        return redirect()
            ->to(route('admin.info_cards.show', $id).'#taal-'.$variant->language)
            ->with('success', 'Taal toegevoegd als concept.');
    }

    public function editVariant(int $id, string $language): View
    {
        return view('adminc.info_cards.variant-form', ['variant' => $this->findVariant($id, $language)]);
    }

    public function updateVariant(InfoCardVariantRequest $request, int $id, string $language): RedirectResponse
    {
        $this->infoCards->saveDraft($this->findVariant($id, $language), $request->validated('content'), $this->actor());

        return redirect()
            ->to(route('admin.info_cards.show', $id).'#taal-'.$language)
            ->with('success', 'Concept opgeslagen. De laatste publicatie blijft zichtbaar tot je opnieuw publiceert.');
    }

    public function publish(InfoCardPublishRequest $request, int $id, string $language): RedirectResponse
    {
        try {
            $version = $this->infoCards->publish($this->findVariant($id, $language), $request->isRelevantChange(), $this->actor());
        } catch (ValidationException $e) {
            return redirect()
                ->to(route('admin.info_cards.show', $id).'#taal-'.$language)
                ->withErrors($e->errors())
                ->with('publish_language', $language);
        }

        return redirect()
            ->to(route('admin.info_cards.show', $id).'#taal-'.$language)
            ->with('success', 'Versie '.$version->version.' gepubliceerd.');
    }

    /**
     * The latest publication with the current template, or the draft (marked as concept) with ?concept=1.
     */
    public function preview(Request $request, int $id, string $language): Response
    {
        return $this->renderOrRefuse(fn () => $this->html($request, $this->findVariant($id, $language)));
    }

    public function pdf(Request $request, int $id, string $language): Response
    {
        $variant = $this->findVariant($id, $language);

        return $this->renderOrRefuse(fn () => response($this->renderer->pdf($this->html($request, $variant)), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="infokaart-'.Str::slug($variant->infoCard->name).'-'.$language.'.pdf"',
        ]));
    }

    /**
     * An earlier content version, read only.
     */
    public function version(int $id, int $versionId): Response
    {
        $version = InfoCardVersion::query()
            ->with('variant.infoCard')
            ->whereKey($versionId)
            ->whereHas('variant', fn ($query) => $query->where('info_card_id', $id))
            ->firstOrFail();

        return $this->renderOrRefuse(fn () => $this->renderer->versionHtml($version));
    }

    private function html(Request $request, InfoCardVariant $variant): string
    {
        if ($request->boolean('concept')) {
            return $this->renderer->draftHtml($variant);
        }

        $latest = $variant->latestVersion;
        abort_if($latest === null, 404, 'Deze taal is nog niet gepubliceerd.');

        return $this->renderer->versionHtml($latest->setRelation('variant', $variant));
    }

    private function renderOrRefuse(callable $render): Response
    {
        try {
            $result = $render();
        } catch (InfoCardUnreadableException $e) {
            return response($e->getMessage(), 422)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return $result instanceof Response ? $result : response($result);
    }

    private function findVariant(int $id, string $language): InfoCardVariant
    {
        return InfoCardVariant::query()
            ->with(['infoCard', 'latestVersion'])
            ->where('info_card_id', $id)
            ->where('language', $language)
            ->firstOrFail();
    }

    private function backWithErrors(Request $request, ValidationException $e): RedirectResponse
    {
        return back()->withErrors($e->errors())->withInput($request->except(InfoCardVariantRequest::FREE_TEXT_FIELDS));
    }

    /**
     * @return list<PreferredLanguage>
     */
    private function missingLanguages(InfoCard $card): array
    {
        return array_values(array_filter(
            PreferredLanguage::cases(),
            fn (PreferredLanguage $language) => $card->variantFor($language->value) === null
        ));
    }

    /**
     * @return array{templates: array<string, string>, products: mixed, productGroups: mixed, languages: list<PreferredLanguage>}
     */
    private function formOptions(): array
    {
        $groups = ProductGroup::query()->get(['id', 'name', 'parent_id']);
        $byId = $groups->keyBy('id');
        $path = function (ProductGroup $group) use ($byId): string {
            $names = [$group->name];
            $seen = [$group->id => true];
            $parentId = $group->parent_id;

            while ($parentId !== null && $byId->has($parentId) && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                array_unshift($names, $byId[$parentId]->name);
                $parentId = $byId[$parentId]->parent_id;
            }

            return implode(' › ', $names);
        };

        return [
            'templates'     => InfoCardTemplate::options(),
            'products'      => Product::query()->orderBy('name')->get(['id', 'name']),
            'productGroups' => $groups->map(fn (ProductGroup $group) => ['id' => $group->id, 'name' => $path($group)])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'languages'     => PreferredLanguage::cases(),
        ];
    }

    private function actor(): User
    {
        /** @var User */
        return auth()->guard('user')->user();
    }
}
