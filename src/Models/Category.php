<?php

namespace Platform\Webshop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Platform\Webshop\Models\Concerns\BelongsToTeam;

class Category extends Model
{
    use BelongsToTeam;

    protected $table = 'webshop_categories';

    protected $fillable = ['team_id', 'name', 'description', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
