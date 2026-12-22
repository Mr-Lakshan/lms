<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\LiveClassAttendance;
use App\Models\User;
use App\Notifications\LiveClassNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Phase 13.2 Live Classes: scheduling, joining, attendance and recordings. */
class LiveClassService
{
    public function __construct(private MediaService $media, private GamificationService $game)
    {
    }

    /** Students who belong in the class: active or completed enrollments. */
    public function students(LiveClass $class): Collection
    {
        return User::whereIn('id', Enrollment::where('course_id', $class->course_id)->whereIn('status', ['active', 'completed'])->select('user_id'))
            ->where('role', 'student')->where('is_active', true)->orderBy('name')->get();
    }

    public function create(array $data, User $by): LiveClass
    {
        $class = LiveClass::create($data + [
            'organization_id' => $by->organization_id,
            'created_by' => $by->id,
            'platform' => LiveClass::detectPlatform($data['join_url']),
        ]);

        $this->notifyStudents($class, 'scheduled');

        return $class;
    }

    public function update(LiveClass $class, array $data): LiveClass
    {
        $data['platform'] = LiveClass::detectPlatform($data['join_url']);
        $class->fill($data);
        $important = $class->isDirty(['starts_at', 'join_url', 'meeting_code', 'duration_minutes']);
        if ($class->isDirty('starts_at')) {
            $class->reminder_sent_at = null; // remind again at the new time
        }
        $class->save();

        if ($important && ! $class->hasEnded()) {
            $this->notifyStudents($class, 'updated');
        }

        return $class;
    }

    public function cancel(LiveClass $class): void
    {
        $class->update(['cancelled_at' => now()]);
        $this->notifyStudents($class, 'cancelled');
    }

    public function restore(LiveClass $class): void
    {
        $class->update(['cancelled_at' => null, 'reminder_sent_at' => null]);
        $this->notifyStudents($class, 'updated');
    }

    public function notifyStudents(LiveClass $class, string $kind): void
    {
        $students = $this->students($class);
        if ($students->isNotEmpty()) {
            Notification::send($students, new LiveClassNotification($class->loadMissing('course'), $kind));
        }
    }

    /* ---------------- Attendance ---------------- */

    /** A student clicked "Join": remember it and mark them present (or late) if nobody marked them yet. */
    public function recordJoin(LiveClass $class, User $student): LiveClassAttendance
    {
        $row = LiveClassAttendance::firstOrNew(['live_class_id' => $class->id, 'user_id' => $student->id]);
        $row->joined_at ??= now();
        $row->join_count = (int) $row->join_count + 1;

        if ($row->status === null) {
            $late = now()->greaterThan($class->starts_at->copy()->addMinutes(LiveClass::LATE_AFTER_MINUTES));
            $row->status = $late ? 'late' : 'present';
        }
        $row->save();

        $this->syncPoints($class, $student, $row->status);

        return $row;
    }

    /** Teacher marks attendance. $statuses: user_id => present|late|absent|excused|'' */
    public function mark(LiveClass $class, array $statuses, User $by, array $notes = []): int
    {
        $allowed = $this->students($class)->keyBy('id');
        $changed = 0;

        foreach ($statuses as $userId => $status) {
            $student = $allowed[(int) $userId] ?? null;
            if (! $student) {
                continue;
            }
            $status = array_key_exists((string) $status, LiveClassAttendance::STATUSES) ? $status : null;
            $row = LiveClassAttendance::firstOrNew(['live_class_id' => $class->id, 'user_id' => $student->id]);
            $note = isset($notes[$userId]) ? mb_substr(trim((string) $notes[$userId]), 0, 255) ?: null : $row->note;

            if ($row->status === $status && $row->note === $note) {
                continue;
            }
            $row->fill(['status' => $status, 'note' => $note, 'marked_by' => $by->id, 'marked_at' => now()])->save();
            $this->syncPoints($class, $student, $status);
            $changed++;
        }

        return $changed;
    }

    /** Everyone not marked yet becomes "absent". */
    public function markRestAbsent(LiveClass $class, User $by): int
    {
        $marked = LiveClassAttendance::where('live_class_id', $class->id)->whereNotNull('status')->pluck('user_id')->all();
        $rest = $this->students($class)->reject(fn ($s) => in_array($s->id, $marked, true));

        return $this->mark($class, $rest->mapWithKeys(fn ($s) => [$s->id => 'absent'])->all(), $by);
    }

    /** Points for attending; taken back if the teacher changes it to absent/excused. */
    private function syncPoints(LiveClass $class, User $student, ?string $status): void
    {
        if (in_array($status, ['present', 'late'], true)) {
            $this->game->award($student, 'live_class_attended', $class, $class->course_id);
        } else {
            $this->game->revoke($student, 'live_class_attended', $class);
        }
    }

    /** Roster for the attendance page: every student with their row (or null). */
    public function roster(LiveClass $class): Collection
    {
        $rows = LiveClassAttendance::where('live_class_id', $class->id)->get()->keyBy('user_id');

        return $this->students($class)->map(fn (User $s) => ['student' => $s, 'attendance' => $rows[$s->id] ?? null]);
    }

    /** present, late, absent, excused, unmarked counts. */
    public function summary(LiveClass $class): array
    {
        $roster = $this->roster($class);
        $counts = array_fill_keys(array_keys(LiveClassAttendance::STATUSES), 0) + ['unmarked' => 0];
        foreach ($roster as $r) {
            $counts[$r['attendance']?->status ?? 'unmarked']++;
        }
        $counts['total'] = $roster->count();
        $counts['rate'] = $counts['total'] ? (int) round(($counts['present'] + $counts['late']) / $counts['total'] * 100) : 0;

        return $counts;
    }

    /* ---------------- Recordings ---------------- */

    public function attachRecording(LiveClass $class, ?UploadedFile $file, ?string $url): void
    {
        $first = ! $class->hasRecording();
        $old = $class->recording_path;

        if ($file) {
            $path = $this->media->store($file, 'live/recordings', 'live_recording', $class, $class->organization_id);
            $class->fill(['recording_path' => $path, 'recording_url' => null]);
        } else {
            $class->fill(['recording_url' => $url, 'recording_path' => null]);
        }
        $class->recording_added_at = now();
        $class->save();

        if ($old && $old !== $class->recording_path) {
            $this->media->delete($old);
        }
        if ($first) {
            $this->notifyStudents($class, 'recording');
        }
    }

    public function removeRecording(LiveClass $class): void
    {
        if ($class->recording_path) {
            $this->media->delete($class->recording_path);
        }
        $class->update(['recording_path' => null, 'recording_url' => null, 'recording_added_at' => null]);
    }

    /* ---------------- Calendar ---------------- */

    /** iCalendar (.ics) file so students and teachers can add the class to their calendar. */
    public function ics(LiveClass $class): string
    {
        $esc = fn (?string $v) => str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], (string) $v);
        $utc = fn ($d) => $d->copy()->setTimezone('UTC')->format('Ymd\THis\Z');
        $description = trim(($class->description ? $class->description . "\n\n" : '')
            . 'Join: ' . $class->join_url
            . ($class->meeting_code ? "\nMeeting ID / passcode: " . $class->meeting_code : ''));

        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . $esc(config('app.name')) . '//Live classes//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:live-class-' . $class->id . '@' . (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'lms'),
            'DTSTAMP:' . $utc(now()),
            'DTSTART:' . $utc($class->starts_at),
            'DTEND:' . $utc($class->endsAt()),
            'SUMMARY:' . $esc($class->title . ' (' . $class->course->title . ')'),
            'DESCRIPTION:' . $esc($description),
            'LOCATION:' . $esc($class->join_url),
            'URL:' . $class->join_url,
            'STATUS:' . ($class->isCancelled() ? 'CANCELLED' : 'CONFIRMED'),
            'BEGIN:VALARM', 'TRIGGER:-PT15M', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc($class->title), 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR',
        ];

        // Lines longer than 75 octets are folded (RFC 5545).
        return implode("\r\n", array_map(fn ($l) => rtrim(chunk_split($l, 74, "\r\n "), "\r\n "), $lines)) . "\r\n";
    }
}
