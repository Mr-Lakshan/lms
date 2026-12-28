<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 14.1 (part 1): two-factor authentication, custom staff roles with permissions,
 * and the activity log.
 *
 * DATETIME (not TIMESTAMP) and existence checks, so it is safe on MySQL servers with
 * explicit_defaults_for_timestamp=OFF and can be run again after a failed attempt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_roles')) {
            Schema::create('staff_roles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->string('name', 60);
                $table->string('description', 255)->nullable();
                $table->json('permissions');
                $table->boolean('is_default')->default(false);   // the built-in "Teacher" role
                $table->timestamps();

                $table->unique(['organization_id', 'name']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable();            // encrypted
                $table->text('two_factor_recovery_codes')->nullable();    // encrypted JSON of hashed codes
                $table->dateTime('two_factor_confirmed_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'staff_role_id')) {
                $table->foreignId('staff_role_id')->nullable()->constrained('staff_roles')->nullOnDelete();
            }
        });

        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'two_factor_policy')) {
                $table->string('two_factor_policy', 10)->default('off');   // off | admins | staff | all
            }
        });

        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action', 50);
                $table->string('subject_type', 50)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('description', 255);
                $table->json('properties')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->dateTime('created_at')->nullable();

                $table->index(['organization_id', 'created_at']);
                $table->index(['user_id', 'created_at']);
                $table->index('action');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('two_factor_policy'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_role_id');
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
        Schema::dropIfExists('staff_roles');
    }
};
