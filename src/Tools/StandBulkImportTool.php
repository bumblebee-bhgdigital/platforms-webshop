<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Services\StandImporter;

class StandBulkImportTool extends WebshopTool
{
    protected array $sideEffects = ['creates', 'updates'];

    public function getName(): string { return 'webshop.stands.bulk.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/stands/bulk - Liest die Standliste einer Aktion ein: stands=[{number, company?, area?}] – '
            . 'nur Firma und Standnummer, KEINE Kontaktdaten. mode=merge (Vorgabe) legt an/aktualisiert per Standnummer; '
            . 'mode=replace deaktiviert zusätzlich alle Stände, die nicht mehr in der Liste stehen (gelöscht wird nichts).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop'   => self::SHOP_PARAM,
            'mode'   => ['type' => 'string', 'enum' => ['merge', 'replace']],
            'stands' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'number' => ['type' => ['string', 'integer']], 'company' => ['type' => ['string', 'null']], 'area' => ['type' => ['string', 'null']],
            ], 'required' => ['number']]],
        ], 'required' => ['shop', 'stands']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);
        $this->validate($args, ['stands' => 'required|array|min:1|max:2000', 'mode' => 'sometimes|in:merge,replace']);

        return ToolResult::success(app(StandImporter::class)->import($shop, $args['stands'], $args['mode'] ?? 'merge'));
    }
}
