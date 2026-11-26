<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Support\Darstellung;

class AccessCodeListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.access-codes.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/access-codes - Listet die Zugangscodes einer Aktion mit Nutzung und ob sie gerade gelten '
            . '(usable_now, blocker: revoked|not_yet_valid|expired|used_up). shared=true heißt Sammelcode für alle. Pflicht: shop.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['shop' => self::SHOP_PARAM], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $codes = $this->shop($teamId, $args['shop'] ?? null)->accessCodes()->orderBy('code')->get();

        return ToolResult::success(['count' => $codes->count(), 'access_codes' => $codes->map(fn ($c) => Darstellung::accessCode($c))->all()]);
    }
}
