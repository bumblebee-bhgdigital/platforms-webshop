<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\AccessCode;

class AccessCodeDeleteTool extends WebshopTool
{
    protected array $sideEffects = ['deletes'];

    public function getName(): string { return 'webshop.access-codes.DELETE'; }

    public function getDescription(): string
    {
        return 'DELETE /webshop/access-codes - Löscht einen noch nie benutzten Zugangscode. Pflicht: access_code_id. '
            . 'Benutzte Codes stattdessen sperren (webshop.access-codes.PUT revoked=true) – Bestellungen verweisen auf sie.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['access_code_id' => ['type' => 'integer']], 'required' => ['access_code_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $code = $this->owned(AccessCode::class, $teamId, $args['access_code_id'] ?? 0);

        if ($code->used_count > 0) {
            return ToolResult::error('Der Code wurde schon benutzt. Stattdessen sperren (revoked=true).', 'IN_USE');
        }

        $code->delete();

        return ToolResult::success(['deleted' => true, 'code' => $code->code]);
    }
}
