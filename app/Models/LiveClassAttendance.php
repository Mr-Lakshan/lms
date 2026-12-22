<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LiveClassAttendance extends Model
{
    public const STATUSES = [
        'present' => 'Present',
        'late' => 'Late',
        'absent' => 'Absent',
        'excused' => 'Excused',
    ];

    protected $fillable = ['live_class_id', 'user_id', 'status', 'joined_at', 'join_count', 'marked_by', 'marked_at', 'note'];

    protected $casts = ['joined_at' => 'datetime', 'marked_at' => 'datetime', 'join_count' => 'integer'];

    public function liveClass()
    {
        return $this->belongsTo(LiveClass::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function badgeClasses(?string $status): string
    {
        return [
            'present' => 'bg-green-100 text-green-800',
            'late' => 'bg-amber-100 text-amber-800',
            'absent' => 'bg-red-100 text-red-700',
            'excused' => 'bg-sky-100 text-sky-800',
        ][$status] ?? 'bg-gray-100 text-gray-600';
    }
}
