<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13.1 Gamification: points ledger, badges, rewards and redemptions,
 * plus per-user totals/streaks and per-organization settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // { enabled, show_leaderboard, points: {...}, levels: [...] }  null = defaults
            $table->json('gamification')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('points')->default(0);          // lifetime earned (level + leaderboard)
            $table->unsignedSmallInteger('streak_days')->default(0);
            $table->unsignedSmallInteger('best_streak')->default(0);
            $table->date('last_active_on')->nullable();
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->integer('points');
            $table->nullableMorphs('subject');
            $table->string('description')->nullable();
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // One award per user, action and thing (e.g. a lesson is worth points once).
            $table->unique(['user_id', 'action', 'subject_type', 'subject_id'], 'point_tx_once');
            $table->index(['organization_id', 'created_at']);
            $table->index(['course_id', 'created_at']);
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40)->nullable();          // built-in badges; null = custom
            $table->string('name', 80);
            $table->string('description')->nullable();
            $table->string('icon', 16)->default('🏅');
            $table->string('color', 20)->default('amber');
            $table->string('criteria', 40)->default('manual');
            $table->unsignedInteger('threshold')->nullable();
            $table->unsignedInteger('points_reward')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'key']);
        });

        Schema::create('user_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->timestamp('awarded_at');
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();

            $table->unique(['user_id', 'badge_id']);
        });

        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('icon', 16)->default('🎁');
            $table->unsignedInteger('cost');
            $table->unsignedInteger('stock')->nullable();   // null = unlimited
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reward_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reward_title', 120);
            $table->unsignedInteger('points');
            $table->string('status', 20)->default('pending');   // pending, approved, rejected
            $table->string('note', 500)->nullable();             // from the student
            $table->string('admin_note', 500)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('badges');
        Schema::dropIfExists('point_transactions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['points', 'streak_days', 'best_streak', 'last_active_on']);
        });
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('gamification');
        });
    }
};
