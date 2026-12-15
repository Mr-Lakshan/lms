<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ForumPost extends Model
{
    protected $fillable = ['topic_id', 'user_id', 'body', 'is_hidden', 'hidden_by', 'edited_at'];

    protected $casts = [
        'is_hidden' => 'boolean',
        'edited_at' => 'datetime',
    ];

    public function topic()
    {
        return $this->belongsTo(ForumTopic::class, 'topic_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
