<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13.5 AI features: AI settings per organization, a usage log (cost control),
 * chatbot history, AI grading suggestions on quiz answers and assignment submissions,
 * and an optional marking rubric on assignments.
 *
 * DATETIME (not TIMESTAMP) and existence checks, so it is safe on MySQL servers with
 * explicit_defaults_for_timestamp=OFF and can be run again after a failed attempt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'ai_settings')) {
                $table->text('ai_settings')->nullable();   // encrypted JSON: features on/off, own key
            }
        });

        if (! Schema::hasTable('ai_usage')) {
            Schema::create('ai_usage', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('feature', 30);                 // grading | chatbot | recommendations | test
                $table->string('provider', 20);
                $table->string('model', 100);
                $table->string('key_owner', 20);               // platform | organization
                $table->unsignedInteger('input_tokens')->default(0);
                $table->unsignedInteger('output_tokens')->default(0);
                $table->boolean('success')->default(true);
                $table->dateTime('created_at')->nullable();

                $table->index(['organization_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('ai_chat_messages')) {
            Schema::create('ai_chat_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
                $table->string('role', 10);                    // user | assistant
                $table->text('content');
                $table->timestamps();

                $table->index(['user_id', 'course_id', 'id']);
            });
        }

        Schema::table('question_responses', function (Blueprint $table) {
            if (! Schema::hasColumn('question_responses', 'ai_review')) {
                $table->json('ai_review')->nullable();
            }
        });
        Schema::table('assignment_submissions', function (Blueprint $table) {
            if (! Schema::hasColumn('assignment_submissions', 'ai_review')) {
                $table->json('ai_review')->nullable();
            }
        });
        Schema::table('assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('assignments', 'rubric')) {
                $table->text('rubric')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('assignments', fn (Blueprint $t) => $t->dropColumn('rubric'));
        Schema::table('assignment_submissions', fn (Blueprint $t) => $t->dropColumn('ai_review'));
        Schema::table('question_responses', fn (Blueprint $t) => $t->dropColumn('ai_review'));
        Schema::dropIfExists('ai_chat_messages');
        Schema::dropIfExists('ai_usage');
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('ai_settings'));
    }
};
