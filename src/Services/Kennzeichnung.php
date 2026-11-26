<?php

namespace Platform\Webshop\Services;

use Platform\Webshop\Models\Additive;
use Platform\Webshop\Models\Allergen;
use Platform\Webshop\Models\Product;

/**
 * Allergene und Zusatzstoffe über ihre Kürzel setzen ("A1, C, G").
 *
 * Unbekannte Kürzel werden NICHT still verworfen, sondern zurückgemeldet –
 * eine fehlende Allergenangabe ist der Fehler, den man am wenigsten sieht.
 */
class Kennzeichnung
{
    /**
     * @param  list<string>|string|null  $allergenCodes  null = nicht ändern
     * @param  list<string>|string|null  $additiveCodes  null = nicht ändern
     * @return array{unknown_allergens: list<string>, unknown_additives: list<string>}
     */
    public function apply(Product $product, array|string|null $allergenCodes, array|string|null $additiveCodes): array
    {
        $out = ['unknown_allergens' => [], 'unknown_additives' => []];

        if ($allergenCodes !== null) {
            [$ids, $out['unknown_allergens']] = $this->resolve(Allergen::class, $product->team_id, $allergenCodes);
            $product->allergens()->sync($ids);
        }

        if ($additiveCodes !== null) {
            [$ids, $out['unknown_additives']] = $this->resolve(Additive::class, $product->team_id, $additiveCodes);
            $product->additives()->sync($ids);
        }

        return $out;
    }

    /** @return list<string> */
    public static function parseCodes(array|string $codes): array
    {
        if (is_string($codes)) {
            $codes = preg_split('/[,;\s]+/', $codes) ?: [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($c) => mb_strtoupper(trim((string) $c)),
            $codes,
        ), fn ($c) => $c !== '')));
    }

    /** @return array{0: list<int>, 1: list<string>} */
    private function resolve(string $class, int $teamId, array|string $codes): array
    {
        $codes = self::parseCodes($codes);

        $found = $class::withoutGlobalScope('team')
            ->where('team_id', $teamId)
            ->whereIn('code', $codes)
            ->pluck('id', 'code');

        $known = array_change_key_case($found->all(), CASE_UPPER);

        return [
            array_values($known),
            array_values(array_diff($codes, array_keys($known))),
        ];
    }
}
