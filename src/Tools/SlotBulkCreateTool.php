<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Services\SlotPlaner;
use Platform\Webshop\Support\Darstellung;

class SlotBulkCreateTool extends WebshopTool
{
    protected array $sideEffects = ['creates'];

    public function getName(): string { return 'webshop.slots.bulk.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/slots/bulk - Legt Lieferzeiten an: jede Uhrzeit aus "times" an jedem Tag aus "dates" '
            . '(ohne dates: an allen Aktionstagen). Beispiel: times=["12:00","13:00","14:00"]. Vorhandene Zeiten werden '
            . 'übersprungen, der Aufruf ist wiederholbar. Optional capacity = höchstens so viele Lieferungen je Zeit (leer = unbegrenzt).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop'     => self::SHOP_PARAM,
            'dates'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'YYYY-MM-DD; leer = alle Aktionstage.'],
            'times'    => ['type' => 'array', 'items' => ['type' => ['string', 'object']], 'description' => '"12:00" oder {time_from, time_to?, label?, capacity?}.'],
            'capacity' => ['type' => ['integer', 'null']],
        ], 'required' => ['shop', 'times']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);
        $this->validate($args, [
            'dates'    => 'sometimes|nullable|array|max:31',
            'dates.*'  => 'date_format:Y-m-d',
            'times'    => 'required|array|min:1|max:48',
            'capacity' => 'sometimes|nullable|integer|min:1',
        ]);

        $result = DB::transaction(fn () => app(SlotPlaner::class)->plan($shop, $args['dates'] ?? null, $args['times'], $args['capacity'] ?? null));

        return ToolResult::success([
            'created_count' => count($result['created']),
            'skipped'       => $result['skipped'],
            'created'       => array_map(fn ($s) => Darstellung::slot($s), $result['created']),
        ]);
    }
}
