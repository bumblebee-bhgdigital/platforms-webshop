<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

/** Position mit eingefrorenem Namen, Preis und Steuersatz. */
class OrderItem extends Model
{
    use BelongsToTeam, ErbtTeam;

    protected $table = 'webshop_order_items';

    protected $fillable = [
        'order_id', 'delivery_id', 'product_id', 'variant_id', 'name', 'variant_name', 'size_label',
        'unit_price_cents', 'tax_rate', 'quantity', 'line_total_cents',
    ];

    protected $casts = [
        'unit_price_cents' => 'integer',
        'tax_rate'         => 'float',
        'quantity'         => 'integer',
        'line_total_cents' => 'integer',
    ];

    protected static function teamParent(): array
    {
        return ['order_id', Order::class];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(OrderDelivery::class, 'delivery_id');
    }

    /** "Wrap – Falafel" */
    public function displayName(): string
    {
        return $this->variant_name ? "{$this->name} – {$this->variant_name}" : $this->name;
    }
}
