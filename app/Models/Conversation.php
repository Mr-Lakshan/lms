<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $fillable = [
        'organization_id',
        'course_id',
        'subject',
        'created_by',
        'last_message_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function participants()
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->withPivot('last_read_at', 'last_read_message_id')
            ->withTimestamps();
    }

    public function messages()
    {
        return $this->hasMany(Message::class)->orderBy('created_at')->orderBy('id');
    }

    public function latestMessage()
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function scopeForUser($query, User $user)
    {
        return $query->whereHas('participants', fn ($q) => $q->where('users.id', $user->id));
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participants()->where('users.id', $user->id)->exists();
    }

    /** The other person in a two-person conversation. */
    public function otherParticipant(User $user): ?User
    {
        return $this->participants->firstWhere('id', '!=', $user->id);
    }

    public function isUnreadFor(User $user): bool
    {
        $me = $this->participants->firstWhere('id', $user->id);
        $latest = $this->latestMessage;

        return $latest
            && $latest->user_id !== $user->id
            && $latest->id > (int) ($me?->pivot?->last_read_message_id ?? 0);
    }

    public function markReadFor(User $user): void
    {
        $this->participants()->updateExistingPivot($user->id, [
            'last_read_at' => now(),
            'last_read_message_id' => $this->messages()->reorder()->max('id'),
        ]);
    }

    /**
     * Find the private conversation between two people (about a course, if given) or start one.
     */
    public static function between(User $a, User $b, ?int $courseId = null, ?string $subject = null): self
    {
        $existing = static::where('organization_id', $a->organization_id)
            ->where('course_id', $courseId)
            ->whereHas('participants', fn ($q) => $q->where('users.id', $a->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $b->id))
            ->has('participants', '=', 2)
            ->first();

        if ($existing) {
            return $existing;
        }

        $conversation = static::create([
            'organization_id' => $a->organization_id,
            'course_id' => $courseId,
            'subject' => $subject,
            'created_by' => $a->id,
        ]);
        $conversation->participants()->attach([$a->id, $b->id]);

        return $conversation;
    }
}
