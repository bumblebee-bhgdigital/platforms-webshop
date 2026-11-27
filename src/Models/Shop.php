<?php

namespace Platform\Webshop\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\HasUuid;

/**
 * Eine Aktion: ein geschlossener Shop für einen Anlass (z. B. "HERA 2027").
 */
class Shop extends Model
{
    use BelongsToTeam, HasUuid;

    public const DEADLINE_FIXED    = 'fixed';
    public const DEADLINE_RELATIVE = 'relative';

    public const CANCELLATION_NONE           = 'none';
    public const CANCELLATION_UNTIL_DEADLINE = 'until_deadline';

    public const STAND_LIST         = 'list';
    public const STAND_FREE         = 'free';
    public const STAND_LIST_OR_FREE = 'list_or_free';

    protected $table = 'webshop_shops';

    protected $fillable = [
        'team_id', 'name', 'slug', 'description', 'notice', 'status',
        'first_day', 'last_day',
        'deadline_mode', 'order_deadline_at', 'deadline_days_before', 'deadline_time',
        'cancellation_mode', 'requires_stand', 'stand_mode',
    ];

    protected $casts = [
        'status'               => ShopStatus::class,
        'first_day'            => 'date',
        'last_day'             => 'date',
        'order_deadline_at'    => 'datetime',
        'deadline_days_before' => 'integer',
        'requires_stand'       => 'boolean',
    ];

    protected $attributes = [
        'status'            => 'draft',
        'deadline_mode'     => self::DEADLINE_FIXED,
        'cancellation_mode' => self::CANCELLATION_NONE,
        'requires_stand'    => true,
        'stand_mode'        => self::STAND_LIST_OR_FREE,
    ];

    public function slots(): HasMany
    {
        return $this->hasMany(DeliverySlot::class, 'shop_id')
            ->orderBy('date')->orderBy('time_from')->orderBy('sort_order');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'webshop_shop_products', 'shop_id', 'product_id')
            ->withPivot(['price_cents', 'max_quantity', 'sort_order', 'is_active'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    public function stands(): HasMany
    {
        return $this->hasMany(Stand::class, 'shop_id')->orderBy('number_sort');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'shop_id');
    }

    public function accessCodes(): HasMany
    {
        return $this->hasMany(AccessCode::class, 'shop_id');
    }

    /**
     * Der Bestellschluss, wie er gemeint ist.
     *
     * Fest: das eingetragene Datum. Relativ: X Tage vor dem ersten Aktionstag
     * um die eingetragene Uhrzeit (ohne Uhrzeit: 23:59).
     *
     * Ohne jede Angabe: Beginn des ersten Aktionstags. PausePlus hat gezeigt,
     * wohin "keine Frist" führt – Termine, die noch am Abend selbst bestellbar
     * waren. Eine Frist am Aktionstag selbst (morgens bestellen, mittags
     * liefern) bleibt dagegen möglich.
     */
    public function orderDeadline(): Carbon
    {
        $frist = match ($this->deadline_mode) {
            self::DEADLINE_RELATIVE => $this->deadline_days_before !== null
                ? $this->first_day->copy()->subDays($this->deadline_days_before)
                    ->setTimeFromTimeString($this->deadline_time ?: '23:59')
                : null,
            default => $this->order_deadline_at?->copy(),
        };

        return $frist ?? $this->first_day->copy()->startOfDay();
    }

    /**
     * Warum (nicht) bestellbar? null = bestellbar.
     *
     * Der Bestellschluss gilt minutengenau einschließlich: "23:59" nimmt
     * eine Bestellung um 23:59:40 noch an.
     */
    public function orderBlocker(?CarbonInterface $now = null): ?string
    {
        $now ??= now();

        if ($this->status !== ShopStatus::Open) {
            return 'status_' . $this->status->value;
        }

        if ($now->gt($this->orderDeadline()->copy()->endOfMinute())) {
            return 'deadline_passed';
        }

        return null;
    }

    public function isOrderable(?CarbonInterface $now = null): bool
    {
        return $this->orderBlocker($now) === null;
    }

    /** Darf der Kunde selbst stornieren? Nur wenn eingestellt, und nur bis zum Bestellschluss. */
    public function isCancellableByCustomer(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->cancellation_mode === self::CANCELLATION_UNTIL_DEADLINE
            && $now->lte($this->orderDeadline()->copy()->endOfMinute());
    }

    public function isMultiDay(): bool
    {
        return ! $this->first_day->isSameDay($this->last_day);
    }
}
