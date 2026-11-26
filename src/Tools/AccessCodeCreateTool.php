<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\Stand;
use Platform\Webshop\Support\Darstellung;

class AccessCodeCreateTool extends WebshopTool
{
    protected array $sideEffects = ['creates'];

    public function getName(): string { return 'webshop.access-codes.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/access-codes - Legt Zugangscodes für eine Aktion an. Sammelcode für alle: code="HERA2027" '
            . '(max_uses leer). Einzelcodes: count=N erzeugt N zufällige Codes mit max_uses (Vorgabe 1) – oder einer mit '
            . 'prefill_company/prefill_stand_id für einen bestimmten Kunden. Groß-/Kleinschreibung und Leerzeichen zählen beim Eingeben nicht.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop'             => self::SHOP_PARAM,
            'code'             => ['type' => 'string', 'description' => 'Fester Code; ohne Angabe wird einer erzeugt.'],
            'count'            => ['type' => 'integer', 'description' => 'Anzahl zufälliger Codes (nur ohne code).'],
            'label'            => ['type' => 'string'],
            'max_uses'         => ['type' => ['integer', 'null'], 'description' => 'null = unbegrenzt (Sammelcode).'],
            'valid_from'       => ['type' => ['string', 'null']],
            'expires_at'       => ['type' => ['string', 'null']],
            'prefill_company'  => ['type' => ['string', 'null']],
            'prefill_stand_id' => ['type' => ['integer', 'null']],
        ], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);
        $data = $this->validate($args, [
            'code'             => 'sometimes|string|min:4|max:40',
            'count'            => 'sometimes|integer|min:1|max:500',
            'label'            => 'sometimes|nullable|string|max:255',
            'max_uses'         => 'sometimes|nullable|integer|min:1',
            'valid_from'       => 'sometimes|nullable|date',
            'expires_at'       => 'sometimes|nullable|date',
            'prefill_company'  => 'sometimes|nullable|string|max:255',
            'prefill_stand_id' => 'sometimes|nullable|integer',
        ]);

        if (isset($data['code'], $data['count'])) {
            return ToolResult::error('Entweder code (ein fester Code) oder count (zufällige Codes) – nicht beides.', 'VALIDATION_ERROR');
        }

        if (! empty($data['prefill_stand_id'])) {
            $stand = Stand::withoutGlobalScope('team')->where('shop_id', $shop->id)->whereKey($data['prefill_stand_id'])->first();

            if (! $stand) {
                return ToolResult::error('Stand gehört nicht zu dieser Aktion.', 'NOT_FOUND');
            }
        }

        if (isset($data['code']) && AccessCode::findForShop($shop, $data['code'])) {
            return ToolResult::error("Den Code {$data['code']} gibt es in dieser Aktion schon.", 'DUPLICATE');
        }

        $anzahl = $data['count'] ?? 1;
        $basis  = array_intersect_key($data, array_flip(['label', 'valid_from', 'expires_at', 'prefill_company', 'prefill_stand_id']));

        // Zufallscodes sind Einzelcodes, ein fester Code ohne max_uses ein Sammelcode.
        $maxUses = array_key_exists('max_uses', $data) ? $data['max_uses'] : (isset($data['code']) ? null : 1);

        $codes = DB::transaction(function () use ($shop, $data, $anzahl, $basis, $maxUses) {
            $out = [];

            for ($i = 0; $i < $anzahl; $i++) {
                $code = $data['code'] ?? $this->freierCode($shop);
                $out[] = AccessCode::create($basis + ['shop_id' => $shop->id, 'code' => $code, 'max_uses' => $maxUses]);
            }

            return $out;
        });

        return ToolResult::success([
            'created_count' => count($codes),
            'access_codes'  => array_map(fn ($c) => Darstellung::accessCode($c->fresh()), $codes),
        ]);
    }

    private function freierCode($shop): string
    {
        do {
            $code = AccessCode::generate();
        } while (AccessCode::findForShop($shop, $code));

        return $code;
    }
}
