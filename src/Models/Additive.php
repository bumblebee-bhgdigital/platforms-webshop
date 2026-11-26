<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Platform\Webshop\Models\Concerns\BelongsToTeam;

/**
 * Zusatzstoff mit Kürzel ("9.1" = Acesulfam-K). Je Team gepflegt – jedes Haus hat
 * seine eigene Legende, und die soll im Shop genauso aussehen wie auf der
 * Speisekarte.
 */
class Additive extends Model
{
    use BelongsToTeam;

    protected $table = 'webshop_additives';

    protected $fillable = ['team_id', 'code', 'name', 'sort_order'];
}
