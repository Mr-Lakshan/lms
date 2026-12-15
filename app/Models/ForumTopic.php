<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ForumTopic extends Model
{
    protected $fillable = [
        'course_id', 'user_id', 'title', 'body', 'is_pinned', 'is_locked', 'is_hidden', 'hidden_by',
        'replies_count', 'last_activity_at', 'last_post_user_id', 'answer_post_id', 'edited_at',
    ];

    protected $casts = [
        'is_pinned' => 'boolean',
        'is_locked' => 'boolean',
        'is_hidden' => 'boolean',
        'replies_count' => 'integer',
        'last_activity_at' => 'datetime',
        'edited_at' => 'datetime',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lastPoster()
    {
        return $this->belongsTo(User::class, 'last_post_user_id');
    }

    public function posts()
    {
        return $this->hasMany(ForumPost::class, 'topic_id');
    }

    public function answer()
    {
        return $this->belongsTo(ForumPost::class, 'answer_post_id');
    }

    public function isSolved(): bool
    {
        return $this->answer_post_id !== null;
    }

    /** Topics a viewer may see: moderators see hidden ones too. */
    public function scopeVisibleFor($query, bool $moderator)
    {
        return $moderator ? $query : $query->where('is_hidden', false);
    }

    /** Recount visible replies and the latest activity after a change. */
    public function refreshStats(): void
    {
        $visible = $this->posts()->where('is_hidden', false);
        $last = (clone $visible)->latest('created_at')->first();

        $this->forceFill([
            'replies_count' => (clone $visible)->count(),
            'last_activity_at' => $last?->created_at ?? $this->created_at,
            'last_post_user_id' => $last?->user_id ?? $this->user_id,
        ]);

        // An accepted answer that was hidden or deleted no longer counts.
        if ($this->answer_post_id && ! (clone $visible)->whereKey($this->answer_post_id)->exists()) {
            $this->answer_post_id = null;
        }

        $this->saveQuietly();
    }
}
