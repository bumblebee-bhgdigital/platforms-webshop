<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\HasContextImage;
use Platform\Webshop\Models\Concerns\HasUuid;

class Product extends Model
{
    use BelongsToTeam, HasContextImage, HasUuid;

    protected $table = 'webshop_products';

    protected $fillable = [
        'team_id', 'category_id', 'name', 'description', 'size_label', 'sku',
        'price_cents', 'tax_rate', 'is_vegetarian', 'is_vegan', 'is_active',
        'sort_order', 'image_context_file_id',
    ];

    protected $casts = [
        'price_cents'   => 'integer',
        'tax_rate'      => 'float',
        'is_vegetarian' => 'boolean',
        'is_vegan'      => 'boolean',
        'is_active'     => 'boolean',
        'sort_order'    => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function allergens(): BelongsToMany
    {
        return $this->belongsToMany(Allergen::class, 'webshop_product_allergen', 'product_id', 'allergen_id');
    }

    public function additives(): BelongsToMany
    {
        return $this->belongsToMany(Additive::class, 'webshop_product_additive', 'product_id', 'additive_id');
    }

    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class, 'webshop_shop_products', 'product_id', 'shop_id')
            ->withPivot(['price_cents', 'max_quantity', 'sort_order', 'is_active']);
    }
}
