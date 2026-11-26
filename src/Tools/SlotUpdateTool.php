<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Carbon;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Services\SlotPlaner;
use Platform\Webshop\Support\Darstellung;

class SlotUpdateTool extends WebshopTool
{
    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.slots.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/slots - Ändert eine Lieferzeit. Pflicht: slot_id. Optional: date, time_from, time_to, label, '
            . 'capacity (null = unbegrenzt), is_active (false = im Shop nicht mehr wählbar).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'slot_id'   => ['type' => 'integer'],
            'date'      => ['type' => 'string'],
            'time_from' => ['type' => 'string'],
            'time_to'   => ['type' => ['string', 'null']],
            'label'     => ['type' => ['string', 'null']],
            'capacity'  => ['type' => ['integer', 'null']],
            'is_active' => ['type' => 'boolean'],
        ], 'required' => ['slot_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $slot   = $this->owned(DeliverySlot::class, $teamId, $args['slot_id'] ?? 0);
        $data   = $this->validate($args, [
            'date'      => 'sometimes|date_format:Y-m-d',
            'time_from' => 'sometimes|string',
            'time_to'   => 'sometimes|nullable|string',
            'label'     => 'sometimes|nullable|string|max:100',
            'capacity'  => 'sometimes|nullable|integer|min:1',
            'is_active' => 'sometimes|boolean',
        ]);
        $planer = app(SlotPlaner::class);

        if (isset($data['date'])) {
            $planer->imZeitraum($slot->shop, Carbon::parse($data['date'])->startOfDay());
        }

        foreach (['time_from', 'time_to'] as $f) {
            if (! empty($data[$f])) {
                $data[$f] = $planer->uhrzeit($data[$f]);
            }
        }

        $slot->update($data);

        return ToolResult::success(Darstellung::slot($slot->fresh()), ['updated' => true]);
    }
}
