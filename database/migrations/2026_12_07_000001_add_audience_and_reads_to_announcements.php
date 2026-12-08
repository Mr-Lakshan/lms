<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Announcements: who they're for (audience), an optional end date, and who has read them.
 *
 * audience: everyone | students | teachers | staff | course
 *   staff  = teachers + org admins
 *   course = students enrolled in course_id
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->string('audience', 20)->default('students')->after('course_id');
            $table->timestamp('expires_at')->nullable()->after('is_pinned');
            $table->unsignedInteger('recipients_count')->default(0)->after('expires_at');
            $table->index(['organization_id', 'audience']);
        });

        // Existing announcements: course ones target the course; the rest went to every student.
        DB::table('announcements')->whereNotNull('course_id')->update(['audience' => 'course']);

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');

            $table->unique(['announcement_id', 'user_id']);
            $table->index(['user_id', 'announcement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'audience']);
            $table->dropColumn(['audience', 'expires_at', 'recipients_count']);
        });
    }
};
