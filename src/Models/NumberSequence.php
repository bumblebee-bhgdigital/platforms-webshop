<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Nummernkreis je Team und Schlüssel (z. B. "order-2027").
 *
 * Fortlaufend und eindeutig. Die Zeile wird gesperrt, damit zwei
 * gleichzeitige Bestellungen nie dieselbe Nummer bekommen – muss deshalb in
 * einer Transaktion laufen.
 */
class NumberSequence extends Model
{
    protected $table = 'webshop_number_sequences';

    protected $fillable = ['team_id', 'key', 'last_value'];

    public static function next(int $teamId, string $key): int
    {
        return DB::transaction(function () use ($teamId, $key) {
            $row = static::query()->where('team_id', $teamId)->where('key', $key)->lockForUpdate()->first();

            if (! $row) {
                // Gleichzeitig angelegt? Der Unique-Index fängt es, insertOrIgnore schluckt es.
                static::query()->insertOrIgnore([
                    'team_id' => $teamId, 'key' => $key, 'last_value' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $row = static::query()->where('team_id', $teamId)->where('key', $key)->lockForUpdate()->first();
            }

            $row->increment('last_value');

            return (int) $row->last_value;
        });
    }
}
