<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reward extends Model
{
    protected $fillable = ['organization_id', 'title', 'description', 'icon', 'cost', 'stock', 'is_active'];

    protected $casts = ['cost' => 'integer', 'stock' => 'integer', 'is_active' => 'boolean'];

    public function redemptions()
    {
        return $this->hasMany(RewardRedemption::class);
    }

    public function inStock(): bool
    {
        return $this->stock === null || $this->stock > 0;
    }
}
