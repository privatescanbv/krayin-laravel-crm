<?php

namespace App\Models;

use App\Casts\EncryptedString;
use App\Casts\UtcDateTime;
use App\Enums\InfoCardTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductGroup;
use Webkul\User\Models\User;

/**
 * An info card (ticket #282): a stable identity with name, template and product/group links. Content, status and
 * versions live per language in {@see InfoCardVariant}. A card counts for orders once at least one language is
 * published; drafts never reach an order or a patient. Times are UTC.
 *
 * @mixin IdeHelperInfoCard
 */
class InfoCard extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'template', 'created_by', 'updated_by'];

    protected $casts = [
        'description' => EncryptedString::class,
        'template'    => InfoCardTemplate::class,
        'created_by'  => 'integer',
        'updated_by'  => 'integer',
        'created_at'  => UtcDateTime::class,
        'updated_at'  => UtcDateTime::class,
    ];

    public function variants(): HasMany
    {
        return $this->hasMany(InfoCardVariant::class)->orderByRaw("case language when 'nl' then 1 when 'de' then 2 else 3 end");
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'info_card_product');
    }

    public function productGroups(): BelongsToMany
    {
        return $this->belongsToMany(ProductGroup::class, 'info_card_product_group');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Cards with at least one published language: only these are selected for or added to an order.
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereHas('variants', fn (Builder $variants) => $variants->whereHas('versions'));
    }

    public function isPublished(): bool
    {
        return $this->variants->contains(fn (InfoCardVariant $variant) => $variant->latestVersion !== null);
    }

    public function variantFor(string $language): ?InfoCardVariant
    {
        return $this->variants->firstWhere('language', $language);
    }

    /**
     * A description that is stored but cannot be decrypted (wrong APP_KEY) reads as null; this tells it apart from none.
     */
    public function descriptionIsUnreadable(): bool
    {
        return $this->description === null && filled($this->getRawOriginal('description'));
    }
}
