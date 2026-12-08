<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per uploaded file, so storage can be measured and managed per organization.
     */
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('mediable');
            $table->string('collection', 40);          // course_thumbnail, lesson_pdf, lesson_video, lesson_image, question_image, logo
            $table->string('disk', 40)->default('public');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0); // bytes, after optimization
            $table->unsignedBigInteger('original_size')->nullable(); // bytes, before optimization
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'collection']);
            $table->index('path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
