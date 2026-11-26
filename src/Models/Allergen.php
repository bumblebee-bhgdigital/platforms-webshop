<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Platform\Webshop\Models\Concerns\BelongsToTeam;

/**
 * Allergen mit Kürzel ("A1" = Weizen). Je Team gepflegt – jedes Haus hat
 * seine eigene Legende, und die soll im Shop genauso aussehen wie auf der
 * Speisekarte.
 */
class Allergen extends Model
{
    use BelongsToTeam;

    protected $table = 'webshop_allergens';

    protected $fillable = ['team_id', 'code', 'name', 'sort_order'];
}
