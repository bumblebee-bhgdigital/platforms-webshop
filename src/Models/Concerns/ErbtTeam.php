<?php

namespace Platform\Webshop\Models\Concerns;

use RuntimeException;

/**
 * team_id eines Kind-Models aus seiner Elternressource ableiten.
 *
 * Der globale Team-Scope schützt nur das Lesen. Würde ein Slot mit der
 * shop_id eines fremden Teams angelegt, landete er sonst still im fremden
 * Shop – oder im eigenen Team, aber unter fremdem Shop. Deshalb gilt: Die
 * team_id kommt IMMER vom Elternteil, nie vom Aufrufer, und ein Elternteil,
 * das es nicht gibt, ist ein Fehler.
 *
 * Das Model nennt Fremdschlüssel und Elternklasse über teamParent().
 */
trait ErbtTeam
{
    /** @return array{0: string, 1: class-string} [Fremdschlüssel, Elternklasse] */
    abstract protected static function teamParent(): array;

    protected static function bootErbtTeam(): void
    {
        static::creating(function ($model): void {
            [$fk, $class] = static::teamParent();

            $teamId = $class::withoutGlobalScope('team')->whereKey($model->{$fk})->value('team_id');

            if (! $teamId) {
                throw new RuntimeException(class_basename($model) . ": {$fk} verweist auf nichts.");
            }

            $model->team_id = $teamId;
        });
    }
}
