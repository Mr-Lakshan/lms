<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12: platform-wide settings (super admin), and the regional / branding / domain
 * options an organization or a user can choose for themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('organizations', function (Blueprint $table) {
            // Empty = use the platform default.
            $table->string('timezone', 64)->nullable();
            $table->string('date_format', 20)->nullable();
            $table->string('time_format', 20)->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('font_family', 50)->nullable();
            $table->string('custom_domain')->nullable()->unique();
            $table->timestamp('custom_domain_verified_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // Empty = follow the organization.
            $table->string('timezone', 64)->nullable();
            $table->string('locale', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['timezone', 'locale']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropUnique(['custom_domain']);
            $table->dropColumn(['timezone', 'date_format', 'time_format', 'locale', 'font_family', 'custom_domain', 'custom_domain_verified_at']);
        });

        Schema::dropIfExists('settings');
    }
};
