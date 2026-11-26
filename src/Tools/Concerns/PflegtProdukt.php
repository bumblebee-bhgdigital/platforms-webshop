<?php

namespace Platform\Webshop\Tools\Concerns;

trait PflegtProdukt
{
    protected function productProperties(): array
    {
        return [
            'name'           => ['type' => 'string'],
            'category_id'    => ['type' => ['integer', 'null'], 'description' => 'Kategorie des Teams.'],
            'category'       => ['type' => 'string', 'description' => 'Statt category_id: Kategoriename; fehlt er, wird die Kategorie angelegt.'],
            'description'    => ['type' => ['string', 'null']],
            'size_label'     => ['type' => ['string', 'null'], 'description' => 'z. B. "0,5 l PET", "1 Portion".'],
            'sku'            => ['type' => ['string', 'null']],
            'price'          => ['type' => ['number', 'string'], 'description' => 'Bruttopreis in Euro (inkl. MwSt. und ggf. Pfand), z. B. 3.5.'],
            'tax_rate'       => ['type' => 'number', 'enum' => [7, 19]],
            'is_vegetarian'  => ['type' => 'boolean'],
            'is_vegan'       => ['type' => 'boolean'],
            'is_active'      => ['type' => 'boolean'],
            'sort_order'     => ['type' => 'integer'],
            'variants'       => ['type' => ['array', 'null'], 'items' => ['type' => ['string', 'object']], 'description' => 'Sorten: ["Hähnchen", {"name":"Falafel","price":6.0}]. Ersetzt die bisherigen Sorten vollständig; ohne Preis gilt der Produktpreis.'],
            'allergen_codes' => ['type' => ['array', 'string'], 'items' => ['type' => 'string'], 'description' => 'Kürzel, z. B. ["A1","G"] oder "A1, G". Ersetzt die bisherigen. Unbekannte werden zurückgemeldet.'],
            'additive_codes' => ['type' => ['array', 'string'], 'items' => ['type' => 'string']],
        ];
    }
}
