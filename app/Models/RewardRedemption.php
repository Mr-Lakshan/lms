<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RewardRedemption extends Model
{
    protected $fillable = [
        'organization_id', 'reward_id', 'user_id', 'reward_title', 'points',
        'status', 'note', 'admin_note', 'handled_by', 'handled_at',
    ];

    protected $casts = ['points' => 'integer', 'handled_at' => 'datetime'];

    public function reward()
    {
        return $this->belongsTo(Reward::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function statusLabel(): string
    {
        return ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Declined'][$this->status] ?? ucfirst($this->status);
    }

    public function statusClasses(): string
    {
        return ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-green-100 text-green-800', 'rejected' => 'bg-gray-100 text-gray-700'][$this->status] ?? 'bg-gray-100 text-gray-700';
    }
}
