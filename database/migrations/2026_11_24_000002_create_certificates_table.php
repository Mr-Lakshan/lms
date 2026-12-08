<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('certificate_number', 40)->unique();   // e.g. CERT-2026-000123
            $table->string('verification_code', 32)->unique();    // public verification code
            // Snapshot so the certificate stays correct if names change later.
            $table->string('student_name');
            $table->string('course_title');
            $table->string('organization_name')->nullable();
            $table->decimal('score', 5, 2)->nullable();            // average quiz score, if any
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'course_id']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('certificate_signatory_name')->nullable();
            $table->string('certificate_signatory_title')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['certificate_signatory_name', 'certificate_signatory_title']);
        });

        Schema::dropIfExists('certificates');
    }
};
