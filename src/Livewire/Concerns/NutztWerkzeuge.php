<?php

namespace Platform\Webshop\Livewire\Concerns;

use Platform\Core\Contracts\ToolContext;
use Platform\Webshop\WebshopServiceProvider;

/**
 * Die Pflegeoberfläche schreibt über dieselben Werkzeuge wie der MCP-Server.
 *
 * Damit gibt es genau eine Stelle für Regeln und Prüfungen: Was per MCP
 * abgelehnt wird (Bestellschluss nach dem letzten Tag, Öffnen ohne
 * Sortiment, fremde IDs …), lehnt auch die Oberfläche ab – mit demselben
 * Satz. Das Team kommt wie beim MCP-Aufruf aus dem eingeloggten Nutzer.
 */
trait NutztWerkzeuge
{
    /**
     * Werkzeug ausführen. Bei Fehler steht die Meldung unter $errorKey und
     * es kommt null zurück.
     */
    protected function werkzeug(string $name, array $args = [], string $errorKey = 'form'): mixed
    {
        $user = auth()->user();
        $team = $user?->currentTeam;

        if (! $user || ! $team) {
            $this->addError($errorKey, 'Kein Team ausgewählt.');

            return null;
        }

        foreach (WebshopServiceProvider::tools() as $tool) {
            if ($tool->getName() !== $name) {
                continue;
            }

            $r = $tool->execute($args, new ToolContext($user, $team));

            if (! $r->success) {
                $this->addError($errorKey, $r->error ?: 'Das hat nicht geklappt.');

                return null;
            }

            return $r->data ?? true;
        }

        throw new \LogicException("Werkzeug {$name} gibt es nicht.");
    }

    protected function gemeldet(string $text): void
    {
        session()->flash('webshop.flash', $text);
    }
}
