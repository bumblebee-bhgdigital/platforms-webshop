<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Tools\Concerns\Kennzeichnungsart;

class LabelBulkUpsertTool extends WebshopTool
{
    use Kennzeichnungsart;

    protected array $sideEffects = ['creates', 'updates'];

    public function getName(): string { return "webshop.{$this->art}.bulk.POST"; }

    public function getDescription(): string
    {
        return "POST /webshop/{$this->art}/bulk - Legt {$this->artLabel()} an oder ändert sie, Schlüssel ist das Kürzel. "
            . 'items=[{code, name, sort_order?}]. Gibt es das Kürzel schon, wird der Name aktualisiert. '
            . 'Tipp: Die Legende eines Hauses lässt sich aus PausePlus übernehmen (reservation.' . $this->art . '.GET).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'sort_order' => ['type' => 'integer'],
            ], 'required' => ['code', 'name']]],
        ], 'required' => ['items']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $this->validate($args, [
            'items'        => 'required|array|min:1|max:200',
            'items.*.code' => 'required|string|max:20',
            'items.*.name' => 'required|string|max:255',
        ]);

        $class   = $this->modelClass();
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($args, $teamId, $class, &$created, &$updated) {
            foreach (array_values($args['items']) as $i => $item) {
                $code = mb_strtoupper(trim($item['code']));
                $row  = $class::withoutGlobalScope('team')->where('team_id', $teamId)->where('code', $code)->first();

                if ($row) {
                    $row->update(['name' => $item['name'], 'sort_order' => $item['sort_order'] ?? $row->sort_order]);
                    $updated++;
                } else {
                    $neu = new $class(['code' => $code, 'name' => $item['name'], 'sort_order' => $item['sort_order'] ?? $i]);
                    $neu->team_id = $teamId;
                    $neu->save();
                    $created++;
                }
            }
        });

        return ToolResult::success(['created_count' => $created, 'updated_count' => $updated]);
    }
}
