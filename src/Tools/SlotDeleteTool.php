<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\DeliverySlot;

class SlotDeleteTool extends WebshopTool
{
    protected array $sideEffects = ['deletes'];

    public function getName(): string { return 'webshop.slots.DELETE'; }

    public function getDescription(): string
    {
        return 'DELETE /webshop/slots - Löscht eine Lieferzeit. Pflicht: slot_id. Sobald Bestellungen darauf zeigen, '
            . 'stattdessen mit webshop.slots.PUT is_active=false aus dem Shop nehmen.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['slot_id' => ['type' => 'integer']], 'required' => ['slot_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $slot = $this->owned(DeliverySlot::class, $teamId, $args['slot_id'] ?? 0);
        $slot->delete();

        return ToolResult::success(['deleted' => true, 'slot_id' => $slot->id]);
    }
}
