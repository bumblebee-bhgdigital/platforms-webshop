<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

/**
 * Eine Lieferung innerhalb einer Bestellung. Datum, Uhrzeit und Beschriftung
 * sind eingefroren – die Lieferliste stimmt auch, wenn der Slot später
 * verschoben oder gelöscht wird.
 */
class OrderDelivery extends Model
{
    use BelongsToTeam, ErbtTeam;

    protected $table = 'webshop_order_deliveries';

    protected $fillable = ['order_id', 'slot_id', 'date', 'time_from', 'time_to', 'label', 'subtotal_cents'];

    protected $casts = [
        'date'           => 'date',
        'subtotal_cents' => 'integer',
    ];

    protected static function teamParent(): array
    {
        return ['order_id', Order::class];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(DeliverySlot::class, 'slot_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'delivery_id')->orderBy('id');
    }
}
