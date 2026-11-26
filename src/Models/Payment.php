<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

class Payment extends Model
{
    use BelongsToTeam, ErbtTeam;

    protected $table = 'webshop_payments';

    protected $fillable = [
        'order_id', 'provider', 'provider_id', 'mode', 'amount_cents', 'currency', 'status', 'method',
        'paid_at', 'refunded_cents', 'refunded_at',
    ];

    protected $casts = [
        'amount_cents'   => 'integer',
        'refunded_cents' => 'integer',
        'paid_at'        => 'datetime',
        'refunded_at'    => 'datetime',
    ];

    protected static function teamParent(): array
    {
        return ['order_id', Order::class];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
