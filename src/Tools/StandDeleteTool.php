<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Stand;

class StandDeleteTool extends WebshopTool
{
    protected array $sideEffects = ['deletes'];

    public function getName(): string { return 'webshop.stands.DELETE'; }

    public function getDescription(): string
    {
        return 'DELETE /webshop/stands - Löscht einen Stand. Pflicht: stand_id. Ist er einem Einzelcode vorbelegt, '
            . 'verliert der Code nur die Vorbelegung.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['stand_id' => ['type' => 'integer']], 'required' => ['stand_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $stand = $this->owned(Stand::class, $teamId, $args['stand_id'] ?? 0);
        $stand->delete();

        return ToolResult::success(['deleted' => true, 'number' => $stand->number]);
    }
}
