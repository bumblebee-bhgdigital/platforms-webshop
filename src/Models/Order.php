<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;
use Platform\Webshop\Models\Concerns\HasUuid;

/**
 * Eine Bestellung: ein Kunde, eine Aktion, eine Zahlung – aber beliebig viele
 * Lieferungen (je Lieferzeit eine).
 *
 * Summen stehen fest in der Bestellung, nicht berechnet: Was auf dem Beleg
 * steht, darf sich nicht ändern, wenn später jemand einen Preis anpasst.
 */
class Order extends Model
{
    use BelongsToTeam, ErbtTeam, HasUuid;

    protected $table = 'webshop_orders';

    protected $fillable = [
        'shop_id', 'number', 'status', 'access_code_id', 'stand_id', 'stand_number',
        'company', 'contact_name', 'email', 'phone', 'notes',
        'billing_street', 'billing_zip', 'billing_city',
        'total_cents', 'tax_totals', 'needs_invoice', 'legal_accepted_at',
        'paid_at', 'cancelled_at', 'cancel_reason', 'cancelled_by', 'mail_status', 'mail_sent_at', 'cancel_mail_status',
    ];

    protected $casts = [
        'status'            => OrderStatus::class,
        'total_cents'       => 'integer',
        'tax_totals'        => 'array',
        'needs_invoice'     => 'boolean',
        'legal_accepted_at' => 'datetime',
        'paid_at'           => 'datetime',
        'cancelled_at'      => 'datetime',
        'mail_sent_at'      => 'datetime',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected static function teamParent(): array
    {
        return ['shop_id', Shop::class];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function stand(): BelongsTo
    {
        return $this->belongsTo(Stand::class, 'stand_id');
    }

    public function accessCode(): BelongsTo
    {
        return $this->belongsTo(AccessCode::class, 'access_code_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(OrderDelivery::class, 'order_id')->orderBy('date')->orderBy('time_from');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id')->latestOfMany();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'order_id')->orderBy('id');
    }

    public function hasBillingAddress(): bool
    {
        return filled($this->billing_street) && filled($this->billing_zip) && filled($this->billing_city);
    }
}
