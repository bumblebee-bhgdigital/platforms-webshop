<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

/**
 * Lieferzeit einer Aktion. Trägt ihr Datum selbst – so ist eine mehrtägige
 * Aktion kein Sonderfall, sondern einfach mehr Slots.
 */
class DeliverySlot extends Model
{
    use BelongsToTeam, ErbtTeam;

    protected $table = 'webshop_delivery_slots';

    protected $fillable = ['shop_id', 'date', 'time_from', 'time_to', 'label', 'capacity', 'is_active', 'sort_order'];

    protected $casts = [
        'date'       => 'date',
        'capacity'   => 'integer',
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function teamParent(): array
    {
        return ['shop_id', Shop::class];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    /** "12:00" bzw. "12:00–13:00", wenn nichts anderes beschriftet ist. */
    public function displayLabel(): string
    {
        if ($this->label) {
            return $this->label;
        }

        $von = substr((string) $this->time_from, 0, 5);
        $bis = $this->time_to ? substr((string) $this->time_to, 0, 5) : null;

        return $bis ? "{$von}–{$bis} Uhr" : "{$von} Uhr";
    }
}
