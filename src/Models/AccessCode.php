<?php

namespace Platform\Webshop\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

/**
 * Zugang zu einer Aktion.
 *
 * Ein Modell für beide Fälle: Ein Sammelcode ("HERA2027", max_uses = null)
 * gilt für alle; ein Einzelcode (max_uses gesetzt, Firma/Stand vorbelegt)
 * gehört einem Kunden.
 */
class AccessCode extends Model
{
    use BelongsToTeam, ErbtTeam;

    /** Ohne 0/O, 1/I/L – Codes werden abgetippt. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    protected $table = 'webshop_access_codes';

    protected $fillable = [
        'shop_id', 'code', 'label', 'max_uses', 'valid_from', 'expires_at', 'revoked_at',
        'prefill_company', 'prefill_stand_id',
    ];

    protected $casts = [
        'max_uses'   => 'integer',
        'used_count' => 'integer',
        'valid_from' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected static function teamParent(): array
    {
        return ['shop_id', Shop::class];
    }

    protected static function booted(): void
    {
        static::creating(function (AccessCode $code): void {
            $code->invite_token ??= (string) Str::uuid();
        });

        static::saving(function (AccessCode $code): void {
            $code->code            = trim($code->code);
            $code->code_normalized = static::normalize($code->code);
        });
    }

    /** "hera 2027" und "HERA2027" sind derselbe Code. */
    public static function normalize(string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', $code));
    }

    public static function generate(int $length = 8): string
    {
        $alphabet = self::ALPHABET;
        $out      = '';

        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }

    /** Findet einen Code einer Aktion, egal wie er getippt wurde. */
    public static function findForShop(Shop $shop, string $eingabe): ?self
    {
        return static::withoutGlobalScope('team')
            ->where('shop_id', $shop->id)
            ->where('code_normalized', static::normalize($eingabe))
            ->first();
    }

    /** Warum nicht nutzbar? null = nutzbar. */
    public function blocker(?CarbonInterface $now = null): ?string
    {
        $now ??= now();

        return match (true) {
            $this->revoked_at !== null                                   => 'revoked',
            $this->valid_from !== null && $now->lt($this->valid_from)    => 'not_yet_valid',
            $this->expires_at !== null && $now->gte($this->expires_at)   => 'expired',
            $this->max_uses !== null && $this->used_count >= $this->max_uses => 'used_up',
            default                                                      => null,
        };
    }

    public function isUsable(?CarbonInterface $now = null): bool
    {
        return $this->blocker($now) === null;
    }

    public function isShared(): bool
    {
        return $this->max_uses === null;
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function prefillStand(): BelongsTo
    {
        return $this->belongsTo(Stand::class, 'prefill_stand_id');
    }
}
