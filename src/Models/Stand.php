<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Webshop\Models\Concerns\BelongsToTeam;
use Platform\Webshop\Models\Concerns\ErbtTeam;

/**
 * Stand aus der Ausstellerliste – ohne Kontaktdaten (die darf der
 * Veranstalter nicht weitergeben). Der Kunde wählt ihn im Shop aus, statt die
 * Nummer einzutippen.
 */
class Stand extends Model
{
    use BelongsToTeam, ErbtTeam;

    protected $table = 'webshop_stands';

    protected $fillable = ['shop_id', 'number', 'company', 'area', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function teamParent(): array
    {
        return ['shop_id', Shop::class];
    }

    protected static function booted(): void
    {
        static::saving(function (Stand $stand): void {
            $stand->number      = trim($stand->number);
            $stand->number_sort = static::sortKey($stand->number);
        });
    }

    /**
     * Natürliche Reihenfolge: A2 vor A10, 9 vor 10.
     *
     * Zahlenfolgen werden auf acht Stellen aufgefüllt, dann sortiert die
     * Datenbank als Text richtig – ohne dass jede Liste in PHP nachsortieren
     * muss. Die Lieferliste läuft genau so den Gang entlang.
     */
    public static function sortKey(string $number): string
    {
        $key = mb_strtolower(trim($number));

        return preg_replace_callback('/\d+/', fn ($m) => str_pad(ltrim($m[0], '0') ?: '0', 8, '0', STR_PAD_LEFT), $key);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }
}
