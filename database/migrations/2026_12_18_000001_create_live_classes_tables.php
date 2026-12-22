<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13.2 Live Classes: scheduled sessions on Zoom / Google Meet / Teams (link pasted by the teacher),
 * attendance per student, and an optional recording (uploaded file or link).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('platform', 20)->default('other');   // zoom, google_meet, teams, other
            $table->string('join_url', 1000);
            $table->string('meeting_code', 100)->nullable();     // meeting ID / passcode shown to students
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->timestamp('cancelled_at')->nullable();
            $table->string('recording_path')->nullable();        // uploaded file on the media disk
            $table->string('recording_url', 1000)->nullable();   // or a link (Zoom cloud, Drive, YouTube)
            $table->timestamp('recording_added_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();

            $table->index(['course_id', 'starts_at']);
            $table->index(['organization_id', 'starts_at']);
        });

        Schema::create('live_class_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->nullable();            // present, late, absent, excused (null = not marked)
            $table->timestamp('joined_at')->nullable();          // first click on "Join"
            $table->unsignedSmallInteger('join_count')->default(0);
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marked_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['live_class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_class_attendances');
        Schema::dropIfExists('live_classes');
    }
};
