<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Facades\DB;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Models\Stand;

/**
 * Standliste einer Aktion einlesen (Firma, Standnummer, Bereich).
 *
 * merge:   neue Stände anlegen, vorhandene (gleiche Nummer) aktualisieren.
 * replace: wie merge, und Stände, die nicht mehr in der Liste stehen, werden
 *          deaktiviert – nicht gelöscht. Spätere Bestellungen zeigen auf sie,
 *          und eine korrigierte Liste darf keine Lieferung ins Leere schicken.
 */
class StandImporter
{
    /**
     * @param  list<array{number: string, company?: ?string, area?: ?string}>  $rows
     * @return array{created: int, updated: int, deactivated: int, failed: list<array{index: int, error: string}>}
     */
    public function import(Shop $shop, array $rows, string $mode = 'merge'): array
    {
        return DB::transaction(function () use ($shop, $rows, $mode) {
            $result  = ['created' => 0, 'updated' => 0, 'deactivated' => 0, 'failed' => []];
            $gesehen = [];

            $vorhanden = Stand::withoutGlobalScope('team')
                ->where('shop_id', $shop->id)
                ->get()
                ->keyBy(fn (Stand $s) => mb_strtoupper($s->number));

            foreach (array_values($rows) as $i => $row) {
                $nummer = trim((string) ($row['number'] ?? ''));

                if ($nummer === '') {
                    $result['failed'][] = ['index' => $i, 'error' => 'Standnummer fehlt.'];
                    continue;
                }

                $key = mb_strtoupper($nummer);

                if (isset($gesehen[$key])) {
                    $result['failed'][] = ['index' => $i, 'error' => "Standnummer {$nummer} steht doppelt in der Liste."];
                    continue;
                }

                $gesehen[$key] = true;

                $attrs = [
                    'number'    => $nummer,
                    'company'   => $this->leerZuNull($row['company'] ?? null),
                    'area'      => $this->leerZuNull($row['area'] ?? null),
                    'is_active' => true,
                ];

                if ($stand = $vorhanden->get($key)) {
                    $stand->update($attrs);
                    $result['updated']++;
                } else {
                    Stand::create($attrs + ['shop_id' => $shop->id]);
                    $result['created']++;
                }
            }

            if ($mode === 'replace') {
                $result['deactivated'] = Stand::withoutGlobalScope('team')
                    ->where('shop_id', $shop->id)
                    ->where('is_active', true)
                    ->get()
                    ->reject(fn (Stand $s) => isset($gesehen[mb_strtoupper($s->number)]))
                    ->each(fn (Stand $s) => $s->update(['is_active' => false]))
                    ->count();
            }

            return $result;
        });
    }

    private function leerZuNull(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
