<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

/** Eine Erstattung – angestoßen von uns oder von außen (Mollie-Dashboard, Bank). */
class Refund extends Model
{
    use BelongsToTeam, ErbtTeam;

    public const SOURCE_TRIGGERED = 'triggered';
    public const SOURCE_EXTERNAL  = 'external';

    protected $table = 'webshop_refunds';

    protected $fillable = [
        'order_id', 'payment_id', 'source', 'provider_refund_id', 'amount_cents', 'status', 'reason', 'error', 'created_by',
    ];

    protected $casts = [
        'amount_cents' => 'integer',
    ];

    protected static function teamParent(): array
    {
        return ['order_id', Order::class];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
