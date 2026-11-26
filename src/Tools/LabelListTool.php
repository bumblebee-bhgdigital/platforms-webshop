<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Tools\Concerns\Kennzeichnungsart;

class LabelListTool extends WebshopTool
{
    use Kennzeichnungsart;

    protected bool $readOnly = true;

    public function getName(): string { return "webshop.{$this->art}.GET"; }

    public function getDescription(): string
    {
        return "GET /webshop/{$this->art} - Listet die {$this->artLabel()} des Teams mit Kürzel (Legende).";
    }

    public function getSchema(): array { return ['type' => 'object', 'properties' => []]; }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $class = $this->modelClass();
        $rows  = $class::withoutGlobalScope('team')->where('team_id', $teamId)->orderBy('sort_order')->orderBy('code')->get(['id', 'code', 'name', 'sort_order']);

        return ToolResult::success(['count' => $rows->count(), $this->art => $rows->toArray()]);
    }
}
