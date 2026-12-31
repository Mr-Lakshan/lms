<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Delete my account" request, reviewed by the organization's admins (Phase 14.1, GDPR). */
class DeletionRequest extends Model
{
    protected $fillable = ['organization_id', 'user_id', 'reason', 'status', 'decided_by', 'decided_at', 'note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
}
