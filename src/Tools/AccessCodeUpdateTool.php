<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Support\Darstellung;

class AccessCodeUpdateTool extends WebshopTool
{
    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.access-codes.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/access-codes - Ändert einen Zugangscode. Pflicht: access_code_id. revoked=true sperrt ihn sofort '
            . '(z. B. wenn ein Sammelcode die Runde gemacht hat), revoked=false gibt ihn wieder frei. Optional: label, max_uses, '
            . 'valid_from, expires_at, prefill_company.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'access_code_id'  => ['type' => 'integer'],
            'revoked'         => ['type' => 'boolean'],
            'label'           => ['type' => ['string', 'null']],
            'max_uses'        => ['type' => ['integer', 'null']],
            'valid_from'      => ['type' => ['string', 'null']],
            'expires_at'      => ['type' => ['string', 'null']],
            'prefill_company' => ['type' => ['string', 'null']],
        ], 'required' => ['access_code_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $code = $this->owned(AccessCode::class, $teamId, $args['access_code_id'] ?? 0);
        $data = $this->validate($args, [
            'revoked'         => 'sometimes|boolean',
            'label'           => 'sometimes|nullable|string|max:255',
            'max_uses'        => 'sometimes|nullable|integer|min:1',
            'valid_from'      => 'sometimes|nullable|date',
            'expires_at'      => 'sometimes|nullable|date',
            'prefill_company' => 'sometimes|nullable|string|max:255',
        ]);

        if (array_key_exists('revoked', $data)) {
            $code->revoked_at = $data['revoked'] ? ($code->revoked_at ?? now()) : null;
            unset($data['revoked']);
        }

        $code->fill($data)->save();

        return ToolResult::success(Darstellung::accessCode($code->fresh()), ['updated' => true]);
    }
}
