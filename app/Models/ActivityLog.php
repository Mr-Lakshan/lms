<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function label(): string
    {
        return \App\Support\ActivityLog::ACTIONS[$this->action][1] ?? $this->action;
    }

    public function group(): string
    {
        return \App\Support\ActivityLog::ACTIONS[$this->action][0] ?? 'other';
    }
}
