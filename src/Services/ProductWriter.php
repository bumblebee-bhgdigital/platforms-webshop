<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Platform\Webshop\Models\Category;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Support\Money;

/**
 * Legt Produkte an bzw. ändert sie – samt Sorten und Kennzeichnung.
 *
 * Eine Stelle für Werkzeuge, Oberfläche und Import, damit dieselbe Eingabe
 * überall dasselbe Produkt ergibt.
 *
 * Eingabe in Euro ("price": 3.5 oder "3,50"), gespeichert in Cent.
 * "variants" ersetzt die Sorten vollständig, wenn angegeben; bestehende
 * Sorten mit gleichem Namen behalten ihre ID (spätere Bestellungen zeigen
 * darauf).
 */
class ProductWriter
{
    public function __construct(private Kennzeichnung $kennzeichnung = new Kennzeichnung())
    {
    }

    /**
     * @return array{product: Product, unknown_allergens: list<string>, unknown_additives: list<string>}
     */
    public function save(int $teamId, array $data, ?Product $product = null): array
    {
        return DB::transaction(function () use ($teamId, $data, $product) {
            $attrs = array_intersect_key($data, array_flip([
                'name', 'description', 'size_label', 'sku', 'is_vegetarian', 'is_vegan', 'is_active', 'sort_order',
            ]));

            if (array_key_exists('price', $data)) {
                $attrs['price_cents'] = Money::toCents($data['price']);
            }

            if (array_key_exists('tax_rate', $data)) {
                $attrs['tax_rate'] = $this->taxRate($data['tax_rate']);
            }

            if (array_key_exists('category_id', $data) || array_key_exists('category', $data)) {
                $attrs['category_id'] = $this->categoryId($teamId, $data);
            }

            if (! $product) {
                foreach (['name', 'price_cents', 'tax_rate'] as $pflicht) {
                    if (! isset($attrs[$pflicht])) {
                        throw new InvalidArgumentException("Pflichtangabe fehlt: " . str_replace('_cents', '', $pflicht));
                    }
                }

                $product = new Product(['team_id' => $teamId]);
                $product->team_id = $teamId;
            }

            $product->fill($attrs)->save();

            if (array_key_exists('variants', $data) && $data['variants'] !== null) {
                $this->syncVariants($product, $data['variants']);
            }

            $unknown = $this->kennzeichnung->apply(
                $product,
                $data['allergen_codes'] ?? null,
                $data['additive_codes'] ?? null,
            );

            return ['product' => $product->fresh(['variants', 'allergens', 'additives', 'category'])] + $unknown;
        });
    }

    private function syncVariants(Product $product, array $variants): void
    {
        $bestehend = $product->variants()->get()->keyBy(fn ($v) => mb_strtolower($v->name));
        $behalten  = [];

        foreach (array_values($variants) as $i => $v) {
            $v    = is_string($v) ? ['name' => $v] : $v;
            $name = trim((string) ($v['name'] ?? ''));

            if ($name === '') {
                throw new InvalidArgumentException('Jede Sorte braucht einen Namen.');
            }

            $attrs = [
                'name'        => $name,
                'price_cents' => isset($v['price']) && $v['price'] !== '' ? Money::toCents($v['price']) : null,
                'is_active'   => $v['is_active'] ?? true,
                'sort_order'  => $v['sort_order'] ?? $i,
            ];

            $variant = $bestehend->get(mb_strtolower($name));

            if ($variant) {
                $variant->update($attrs);
            } else {
                $variant = $product->variants()->create($attrs);
            }

            $behalten[] = $variant->id;
        }

        $product->variants()->whereNotIn('id', $behalten)->delete();
    }

    private function taxRate(mixed $rate): float
    {
        $rate    = (float) str_replace(',', '.', (string) $rate);
        $erlaubt = config('webshop.tax_rates', [7.0, 19.0]);

        if (! in_array($rate, array_map('floatval', $erlaubt), true)) {
            throw new InvalidArgumentException('Steuersatz ' . $rate . ' nicht erlaubt (erlaubt: ' . implode(', ', $erlaubt) . ').');
        }

        return $rate;
    }

    /** category_id (des Teams) oder category als Name – fehlt der Name, wird die Kategorie angelegt. */
    private function categoryId(int $teamId, array $data): ?int
    {
        if (! empty($data['category_id'])) {
            $id = Category::withoutGlobalScope('team')->where('team_id', $teamId)->whereKey($data['category_id'])->value('id');

            if (! $id) {
                throw new InvalidArgumentException('Kategorie nicht gefunden (oder gehört nicht zum Team).');
            }

            return $id;
        }

        $name = trim((string) ($data['category'] ?? ''));

        if ($name === '') {
            return null;
        }

        $kategorie = Category::withoutGlobalScope('team')->where('team_id', $teamId)->where('name', $name)->first();

        if (! $kategorie) {
            $kategorie = new Category(['name' => $name, 'sort_order' => (int) Category::withoutGlobalScope('team')->where('team_id', $teamId)->max('sort_order') + 1]);
            $kategorie->team_id = $teamId;
            $kategorie->save();
        }

        return $kategorie->id;
    }
}
