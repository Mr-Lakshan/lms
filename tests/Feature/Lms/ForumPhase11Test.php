<?php

namespace Tests\Feature\Lms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ForumPhase11Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;
    protected User $classmate;   // second enrolled student
    protected User $outsider;    // same org, not enrolled

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpOrganization();
        $this->course = $this->makeCourse(['title' => 'Chemistry']);
        $this->classmate = $this->makeUser('student', $this->org);
        $this->outsider = $this->makeUser('student', $this->org);
        foreach ([$this->student, $this->classmate] as $s) {
            Enrollment::create(['user_id' => $s->id, 'course_id' => $this->course->id, 'status' => 'active', 'enrolled_at' => now()]);
        }
    }

    private function startTopic(User $as, array $data = [])
    {
        return $this->actingAs($as)->post(route('forum.store', $this->course), $data + ['title' => 'How do I balance equations?', 'body' => 'I get stuck on step 2.']);
    }

    private function topic(): ForumTopic
    {
        return ForumTopic::latest('id')->firstOrFail();
    }

    private function reply(User $as, ForumTopic $topic, string $body = 'Count atoms on both sides.')
    {
        return $this->actingAs($as)->post(route('forum.reply', $topic), ['body' => $body]);
    }

    /* ---------- Topics & replies ---------- */

    public function test_student_starts_topic_and_teacher_is_notified(): void
    {
        $this->startTopic($this->student)->assertRedirect()->assertSessionHasNoErrors();
        $topic = $this->topic();
        $this->assertSame($this->student->id, $topic->user_id);
        $this->assertFalse($topic->is_pinned);

        $this->assertSame(['forum_topic'], $this->teacher->notifications()->get()->pluck('data.type')->all());

        $this->actingAs($this->classmate)->get(route('forum.index', $this->course))->assertOk()->assertSee('How do I balance equations?');
        $this->actingAs($this->classmate)->get(route('forum.show', $topic))->assertOk()->assertSee('I get stuck on step 2.');
        $this->actingAs($this->student)->get(route('forum.overview'))->assertOk()->assertSee('Chemistry')->assertSee('1 topic');

        // Validation
        $this->startTopic($this->student, ['title' => 'x', 'body' => ''])->assertSessionHasErrors(['title', 'body']);
    }

    public function test_replies_notify_author_and_earlier_participants(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();

        $this->reply($this->classmate, $topic)->assertRedirect();
        $this->reply($this->teacher, $topic, 'Good advice. Also check charges.');

        $topic->refresh();
        $this->assertSame(2, $topic->replies_count);
        $this->assertSame($this->teacher->id, $topic->last_post_user_id);

        $types = fn (User $u) => $u->fresh()->notifications()->get()->pluck('data.type')->sort()->values()->all();
        $this->assertSame(['forum_reply', 'forum_reply'], $types($this->student));      // both replies
        $this->assertSame(['forum_reply'], $types($this->classmate));                   // teacher's reply only
        $this->assertSame(['forum_topic'], $types($this->teacher));                     // nobody replied after the teacher
        $this->assertSame([], $types($this->outsider));
        // Reply emails are off by default.
        Mail::assertNothingSent();
    }

    public function test_access_is_limited_to_enrolled_students_and_course_staff(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();

        $this->actingAs($this->outsider)->get(route('forum.index', $this->course))->assertForbidden();
        $this->actingAs($this->outsider)->get(route('forum.show', $topic))->assertForbidden();
        $this->reply($this->outsider, $topic)->assertForbidden();
        $this->actingAs($this->outsider)->get(route('forum.overview'))->assertOk()->assertDontSee('Chemistry');

        $otherTeacher = $this->makeUser('teacher', $this->org);
        $this->actingAs($otherTeacher)->get(route('forum.index', $this->course))->assertForbidden();

        $foreign = $this->makeUser('org_admin', Organization::create(['name' => 'Other', 'status' => 'active']));
        $this->actingAs($foreign)->get(route('forum.show', $topic))->assertForbidden();

        // Admins and the course teacher moderate.
        $this->actingAs($this->admin)->get(route('forum.show', $topic))->assertOk()->assertSee('Lock');
        $this->actingAs($this->teacher)->get(route('forum.show', $topic))->assertOk()->assertSee('Pin');
        $this->actingAs($this->student)->get(route('forum.show', $topic))->assertOk()->assertDontSee('Show to students');

        // Students who dropped out lose access.
        Enrollment::where('user_id', $this->classmate->id)->update(['status' => 'dropped']);
        $this->actingAs($this->classmate)->get(route('forum.show', $topic))->assertForbidden();
    }

    public function test_teacher_can_turn_the_discussion_off(): void
    {
        $this->actingAs($this->teacher)->post(route('forum.toggle', $this->course))->assertRedirect();
        $this->assertFalse($this->course->fresh()->forum_enabled);

        $this->actingAs($this->student)->get(route('forum.index', $this->course))->assertForbidden();
        $this->startTopic($this->student)->assertForbidden();
        $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()->assertDontSee('Course discussion');
        $this->actingAs($this->teacher)->get(route('forum.index', $this->course))->assertOk()->assertSee('Discussion is turned off');

        $this->actingAs($this->teacher)->post(route('forum.toggle', $this->course));
        $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()->assertSee('Course discussion');
        $this->actingAs($this->student)->post(route('forum.toggle', $this->course))->assertForbidden();
    }

    /* ---------- Moderation ---------- */

    public function test_pin_lock_and_hide_topics(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();
        $mod = fn (string $action) => $this->actingAs($this->teacher)->post(route('forum.moderate', $topic), ['action' => $action]);

        $mod('pin')->assertRedirect();
        $mod('lock');
        $topic->refresh();
        $this->assertTrue($topic->is_pinned);
        $this->assertTrue($topic->is_locked);

        // Locked: students can't reply or edit, the teacher still can.
        $this->reply($this->classmate, $topic)->assertForbidden();
        $this->actingAs($this->student)->get(route('forum.edit', $topic))->assertForbidden();
        $this->reply($this->teacher, $topic, 'Closing this one.')->assertRedirect();
        $this->actingAs($this->student)->get(route('forum.show', $topic))->assertOk()->assertSee('This topic is locked');

        // Hidden: gone for students, still visible to staff.
        $mod('hide');
        $this->actingAs($this->classmate)->get(route('forum.show', $topic))->assertNotFound();
        $this->actingAs($this->classmate)->get(route('forum.index', $this->course))->assertOk()->assertDontSee('How do I balance equations?');
        $this->actingAs($this->teacher)->get(route('forum.index', $this->course))->assertOk()->assertSee('How do I balance equations?')->assertSee('Hidden');

        $this->actingAs($this->student)->post(route('forum.moderate', $topic), ['action' => 'unhide'])->assertForbidden();
        $this->actingAs($this->teacher)->post(route('forum.moderate', $topic), ['action' => 'explode'])->assertSessionHasErrors('action');
    }

    public function test_hiding_and_deleting_replies_keeps_counts_right(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();
        $this->reply($this->classmate, $topic, 'Rude reply');
        $this->reply($this->teacher, $topic, 'Helpful reply');
        $rude = ForumPost::where('body', 'Rude reply')->first();

        $this->actingAs($this->teacher)->post(route('forum.posts.moderate', $rude), ['action' => 'hide'])->assertRedirect();
        $this->assertSame(1, $topic->fresh()->replies_count);
        // (The bell may still hold the earlier reply notification, so check the thread itself.)
        $this->assertSame(['Helpful reply'], $this->actingAs($this->student)->get(route('forum.show', $topic))->assertOk()
            ->viewData('posts')->getCollection()->pluck('body')->all());
        $this->actingAs($this->teacher)->get(route('forum.show', $topic))->assertOk()->assertSee('Rude reply');
        // The author can't edit a hidden reply.
        $this->actingAs($this->classmate)->put(route('forum.posts.update', $rude), ['body' => 'Sneaky edit'])->assertForbidden();

        $this->actingAs($this->teacher)->delete(route('forum.posts.destroy', $rude))->assertRedirect();
        $this->assertDatabaseMissing('forum_posts', ['id' => $rude->id]);
        $this->assertSame(1, $topic->fresh()->replies_count);
    }

    public function test_authors_edit_and_delete_their_own_posts_only(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();

        $this->actingAs($this->student)->put(route('forum.update', $topic), ['title' => 'Balancing equations (step 2)', 'body' => 'Updated'])->assertRedirect();
        $this->assertNotNull($topic->fresh()->edited_at);
        $this->actingAs($this->classmate)->put(route('forum.update', $topic), ['title' => 'Hijack', 'body' => 'x'])->assertForbidden();
        // A student can't pin their own topic.
        $this->actingAs($this->student)->put(route('forum.update', $topic), ['title' => 'Balancing', 'body' => 'Updated', 'is_pinned' => 1]);
        $this->assertFalse($topic->fresh()->is_pinned);

        $this->reply($this->classmate, $topic, 'First answer');
        $post = ForumPost::firstOrFail();
        $this->actingAs($this->classmate)->put(route('forum.posts.update', $post), ['body' => 'Better answer'])->assertRedirect();
        $this->assertSame('Better answer', $post->fresh()->body);
        $this->assertNotNull($post->fresh()->edited_at);
        $this->actingAs($this->student)->put(route('forum.posts.update', $post), ['body' => 'Changed by someone else'])->assertForbidden();
        $this->actingAs($this->student)->delete(route('forum.posts.destroy', $post))->assertForbidden();

        // A topic with replies can only be deleted by staff.
        $this->actingAs($this->student)->delete(route('forum.destroy', $topic))->assertForbidden();
        $this->actingAs($this->teacher)->delete(route('forum.destroy', $topic))->assertRedirect(route('forum.index', $this->course));
        $this->assertSame(0, ForumPost::count());

        // Without replies the author can delete it.
        $this->startTopic($this->student, ['title' => 'Oops, wrong course']);
        $this->actingAs($this->student)->delete(route('forum.destroy', $this->topic()))->assertRedirect();
        $this->assertSame(0, ForumTopic::count());
    }

    public function test_marking_the_answer(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();
        $this->reply($this->classmate, $topic, 'Count atoms on both sides.');
        $post = ForumPost::firstOrFail();

        $this->actingAs($this->classmate)->post(route('forum.answer', $topic), ['post_id' => $post->id])->assertForbidden();
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $post->id])->assertRedirect();
        $this->assertSame($post->id, $topic->fresh()->answer_post_id);

        $this->actingAs($this->classmate)->get(route('forum.index', [$this->course, 'filter' => 'solved']))->assertOk()->assertSee('How do I balance equations?');
        $this->actingAs($this->classmate)->get(route('forum.show', $topic))->assertOk()->assertSee('✓ Answer');

        // Same post again unmarks it; a hidden answer stops counting.
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $post->id]);
        $this->assertNull($topic->fresh()->answer_post_id);
        $this->actingAs($this->teacher)->post(route('forum.answer', $topic), ['post_id' => $post->id]);
        $this->actingAs($this->teacher)->post(route('forum.posts.moderate', $post), ['action' => 'hide']);
        $this->assertNull($topic->fresh()->answer_post_id);

        // Students can't accept their own reply; staff can.
        $this->reply($this->student, $topic, 'My own follow-up');
        $own = ForumPost::where('body', 'My own follow-up')->first();
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $own->id])->assertStatus(422);

        // A reply from another topic can't be the answer.
        $this->startTopic($this->classmate, ['title' => 'Another question']);
        $this->reply($this->student, $this->topic(), 'Elsewhere');
        $foreign = ForumPost::where('body', 'Elsewhere')->first();
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $foreign->id])->assertNotFound();
    }

    /* ---------- Listing, search, safety ---------- */

    public function test_filters_search_and_pinned_first(): void
    {
        $this->startTopic($this->student, ['title' => 'Old pinned rules', 'body' => 'Read first']);
        $pinned = $this->topic();
        $this->actingAs($this->teacher)->post(route('forum.moderate', $pinned), ['action' => 'pin']);
        $this->startTopic($this->classmate, ['title' => 'Unanswered about moles', 'body' => 'Avogadro?']);
        $this->startTopic($this->student, ['title' => 'Answered about ions', 'body' => 'Charges?']);
        $this->reply($this->classmate, $this->topic(), 'Ions have a charge, see https://example.com/ions');

        $titles = fn (array $q, User $as) => $this->actingAs($as)->get(route('forum.index', ['course' => $this->course] + $q))
            ->assertOk()->viewData('topics')->getCollection()->pluck('title')->all();

        $this->assertSame('Old pinned rules', $titles([], $this->student)[0]);
        $this->assertEqualsCanonicalizing(['Old pinned rules', 'Unanswered about moles'], $titles(['filter' => 'unanswered'], $this->student));
        $this->assertEqualsCanonicalizing(['Unanswered about moles', 'Answered about ions'], $titles(['filter' => 'mine'], $this->classmate));
        $this->assertSame(['Unanswered about moles'], $titles(['q' => 'avogadro'], $this->student));
        $this->assertSame(['Answered about ions'], $titles(['q' => 'example.com/ions'], $this->student)); // matches reply text
        $this->assertSame([], $titles(['q' => '100%'], $this->student));
    }

    public function test_text_is_escaped_and_links_are_clickable(): void
    {
        $this->startTopic($this->student, ['title' => '<b>Bold</b> title', 'body' => "<script>alert(1)</script>\nSee https://example.com/a?b=1"]);
        $html = $this->actingAs($this->classmate)->get(route('forum.show', $this->topic()))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;<br />', $html);
        $this->assertStringContainsString('href="https://example.com/a?b=1"', $html);
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt; title', $html);
    }

    public function test_posting_is_rate_limited(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();
        for ($i = 0; $i < 20; $i++) {
            $this->reply($this->classmate, $topic, "Reply {$i}")->assertRedirect();
        }
        $this->reply($this->classmate, $topic, 'One too many')->assertStatus(429);
    }

    public function test_pages_and_links_for_every_role(): void
    {
        $this->startTopic($this->student);
        $topic = $this->topic();

        $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()->assertSee(route('forum.index', $this->course));
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee('Discussions');
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee(route('forum.overview'));
        $this->actingAs($this->teacher)->get(route('forum.overview'))->assertOk()->assertSee('1 unanswered');
        $this->actingAs($this->admin)->get(route('admin.courses.content', $this->course))->assertOk()->assertSee('Discussion (1)');
        $this->actingAs($this->admin)->get(route('forum.overview'))->assertOk()->assertSee('Chemistry');
        $this->actingAs($this->teacher)->get(route('forum.create', $this->course))->assertOk()->assertSee('Pin to the top');
        $this->actingAs($this->student)->get(route('forum.create', $this->course))->assertOk()->assertDontSee('Pin to the top');

        // A notification takes you straight to the topic.
        $n = $this->teacher->notifications()->first();
        $this->actingAs($this->teacher)->get(route('notifications.open', $n->id))->assertRedirect(route('forum.show', $topic));
    }
}
