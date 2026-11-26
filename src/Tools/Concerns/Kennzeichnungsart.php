<?php

namespace Platform\Webshop\Tools\Concerns;

use Platform\Webshop\Models\Additive;
use Platform\Webshop\Models\Allergen;

/**
 * Allergene und Zusatzstoffe teilen sich ihre Werkzeuge – gleiche Form,
 * anderes Model. Die Art kommt über den Konstruktor.
 */
trait Kennzeichnungsart
{
    public function __construct(private string $art = 'allergens')
    {
        if (! in_array($art, ['allergens', 'additives'], true)) {
            throw new \InvalidArgumentException("Unbekannte Art: {$art}");
        }
    }

    protected function modelClass(): string
    {
        return $this->art === 'allergens' ? Allergen::class : Additive::class;
    }

    protected function artLabel(): string
    {
        return $this->art === 'allergens' ? 'Allergene' : 'Zusatzstoffe';
    }
}
