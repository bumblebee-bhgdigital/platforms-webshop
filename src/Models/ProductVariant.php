<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

class ProductVariant extends Model
{
    use BelongsToTeam, ErbtTeam;

    protected $table = 'webshop_product_variants';

    protected $fillable = ['product_id', 'name', 'price_cents', 'is_active', 'sort_order'];

    protected $casts = ['price_cents' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    protected static function teamParent(): array
    {
        return ['product_id', Product::class];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** Ohne eigenen Preis gilt der des Produkts. */
    public function effectivePriceCents(): int
    {
        return $this->price_cents ?? $this->product->price_cents;
    }
}
