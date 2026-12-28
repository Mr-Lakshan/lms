<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named set of permissions for teachers (Phase 14.1). One per organization is the built-in "Teacher" role. */
class StaffRole extends Model
{
    protected $fillable = ['organization_id', 'name', 'description', 'permissions', 'is_default'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_default' => 'boolean'];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, (array) $this->permissions, true);
    }
}
