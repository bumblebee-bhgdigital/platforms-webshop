<?php

namespace Platform\Webshop\Tools;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Shop;

/**
 * Gemeinsamer Rahmen der Webshop-Werkzeuge.
 *
 * Jedes Werkzeug läuft im Team aus dem Kontext – nie in einem, das der
 * Aufrufer angibt. Fremde IDs ergeben NOT_FOUND, nicht die fremde Ressource.
 * Fachfehler (InvalidArgumentException) kommen als VALIDATION_ERROR zurück,
 * mit dem Satz, den ein Mensch versteht.
 */
abstract class WebshopTool implements ToolContract, ToolMetadataContract
{
    abstract protected function handle(array $args, int $teamId): ToolResult;

    /** Liest nur? Steuert die Metadaten. */
    protected bool $readOnly = false;

    /** @var list<string> */
    protected array $sideEffects = [];

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        $teamId = $context->team?->id;

        if (! $teamId) {
            return ToolResult::error('Kein Team-Kontext vorhanden.', 'MISSING_TEAM');
        }

        try {
            return $this->handle($arguments, (int) $teamId);
        } catch (ValidationException $e) {
            return ToolResult::error(collect($e->errors())->flatten()->first() ?? 'Ungültige Eingabe.', 'VALIDATION_ERROR');
        } catch (InvalidArgumentException $e) {
            return ToolResult::error($e->getMessage(), 'VALIDATION_ERROR');
        } catch (ModelNotFoundException $e) {
            return ToolResult::error(class_basename($e->getModel()) . ' nicht gefunden (oder gehört nicht zum Team).', 'NOT_FOUND');
        } catch (\Throwable $e) {
            return ToolResult::error('Fehler in ' . $this->getName() . ': ' . $e->getMessage(), 'EXECUTION_ERROR');
        }
    }

    protected function validate(array $args, array $rules): array
    {
        return Validator::make($args, $rules)->validate();
    }

    /** Aktion des Teams per uuid, id oder slug. */
    protected function shop(int $teamId, mixed $ref): Shop
    {
        if ($ref === null || $ref === '') {
            throw new InvalidArgumentException('Parameter "shop" fehlt (uuid, id oder slug der Aktion).');
        }

        return Shop::withoutGlobalScope('team')
            ->where('team_id', $teamId)
            ->where(function ($q) use ($ref) {
                $q->where('uuid', (string) $ref)->orWhere('slug', (string) $ref);

                if (is_numeric($ref)) {
                    $q->orWhere('id', (int) $ref);
                }
            })
            ->firstOrFail();
    }

    /** Model des Teams per ID, sonst NOT_FOUND. */
    protected function owned(string $class, int $teamId, mixed $id)
    {
        return $class::withoutGlobalScope('team')->where('team_id', $teamId)->whereKey($id)->firstOrFail();
    }

    protected const SHOP_PARAM = ['type' => ['string', 'integer'], 'description' => 'Aktion: uuid, id oder slug.'];

    public function getMetadata(): array
    {
        $name  = $this->getName();
        $parts = explode('.', $name);

        return [
            'category'      => $this->readOnly ? 'query' : 'action',
            'tags'          => array_values(array_unique(['webshop', $parts[1] ?? 'webshop'])),
            'requires_team' => true,
            'read_only'     => $this->readOnly,
            'side_effects'  => $this->readOnly ? [] : $this->sideEffects,
            'risk_level'    => $this->readOnly ? 'safe' : (in_array('deletes', $this->sideEffects, true) ? 'destructive' : 'write'),
        ];
    }
}
