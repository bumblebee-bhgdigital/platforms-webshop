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
            . 'items=[{code, name, sort_order?, previous_code?}]. Gibt es das Kürzel schon, wird der Name aktualisiert. '
            . 'previous_code benennt ein Kürzel um – die Zuordnung zu den Produkten bleibt. '
            . 'only_missing=true legt nur an, was fehlt, und lässt vorhandene Einträge unverändert (z. B. für die Standard-Legende). '
            . 'Tipp: Die Legende eines Hauses lässt sich aus PausePlus übernehmen (reservation.' . $this->art . '.GET).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'sort_order' => ['type' => 'integer'],
                'previous_code' => ['type' => 'string'],
            ], 'required' => ['code', 'name']]],
            'only_missing' => ['type' => 'boolean'],
        ], 'required' => ['items']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $this->validate($args, [
            'items'        => 'required|array|min:1|max:200',
            'items.*.code' => 'required|string|max:20',
            'items.*.name' => 'required|string|max:255',
            'items.*.previous_code' => 'sometimes|nullable|string|max:20',
            'only_missing' => 'sometimes|boolean',
        ]);

        $nurFehlende = (bool) ($args['only_missing'] ?? false);

        $class   = $this->modelClass();
        $created = 0;
        $updated = 0;

        try {
            DB::transaction(function () use ($args, $teamId, $class, $nurFehlende, &$created, &$updated) {
                foreach (array_values($args['items']) as $i => $item) {
                    $code  = mb_strtoupper(trim($item['code']));
                    $vorher = filled($item['previous_code'] ?? null) ? mb_strtoupper(trim($item['previous_code'])) : null;
                    $suche = fn (string $c) => $class::withoutGlobalScope('team')->where('team_id', $teamId)->where('code', $c)->first();

                    // Umbenennen: derselbe Datensatz, also bleiben die Produkte dran.
                    if ($vorher !== null && $vorher !== $code) {
                        $alt = $suche($vorher);
                        if (! $alt) {
                            throw new \DomainException("Kürzel {$vorher} gibt es nicht.");
                        }
                        if ($suche($code)) {
                            throw new \DomainException("Kürzel {$code} gibt es schon.");
                        }
                        $alt->update(['code' => $code, 'name' => $item['name'], 'sort_order' => $item['sort_order'] ?? $alt->sort_order]);
                        $updated++;

                        continue;
                    }

                    $row = $suche($code);

                    if ($row && $nurFehlende) {
                        continue;
                    }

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
        } catch (\DomainException $e) {
            // Ganze Liste zurückgerollt – lieber nichts als die Hälfte.
            return ToolResult::error($e->getMessage(), 'VALIDATION_ERROR');
        }

        return ToolResult::success(['created_count' => $created, 'updated_count' => $updated]);
    }
}
