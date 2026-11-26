<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Tools\Concerns\Kennzeichnungsart;

class LabelDeleteTool extends WebshopTool
{
    use Kennzeichnungsart;

    protected array $sideEffects = ['deletes'];

    public function getName(): string { return "webshop.{$this->art}.DELETE"; }

    public function getDescription(): string
    {
        return "DELETE /webshop/{$this->art} - Löscht einen Eintrag der {$this->artLabel()} per code. "
            . 'Ist er Produkten zugeordnet, nur mit force=true – die Kennzeichnung verschwindet dann dort.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['code' => ['type' => 'string'], 'force' => ['type' => 'boolean']], 'required' => ['code']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $class = $this->modelClass();
        $row   = $class::withoutGlobalScope('team')->where('team_id', $teamId)
            ->where('code', mb_strtoupper(trim((string) ($args['code'] ?? ''))))->firstOrFail();

        $pivot    = $this->art === 'allergens' ? 'webshop_product_allergen' : 'webshop_product_additive';
        $spalte   = $this->art === 'allergens' ? 'allergen_id' : 'additive_id';
        $genutzt  = \Illuminate\Support\Facades\DB::table($pivot)->where($spalte, $row->id)->count();

        if ($genutzt > 0 && empty($args['force'])) {
            return ToolResult::error("Kürzel {$row->code} ist {$genutzt} Produkt(en) zugeordnet. Mit force=true trotzdem löschen.", 'IN_USE');
        }

        $row->delete();

        return ToolResult::success(['deleted' => true, 'code' => $row->code, 'removed_from_products' => $genutzt]);
    }
}
