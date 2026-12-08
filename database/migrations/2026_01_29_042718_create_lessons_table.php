<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained()->onDelete('cascade');
            
            $table->string('title');
            $table->enum('content_type', ['video', 'text', 'pdf', 'quiz'])->default('text');
            $table->longText('content')->nullable(); // For text content
            $table->string('video_url')->nullable(); // YouTube/Vimeo URL or uploaded video
            $table->string('attachment')->nullable(); // PDF or other files
            
            $table->integer('duration_minutes')->nullable();
            $table->integer('order')->default(0);
            $table->boolean('is_free')->default(false); // Preview lesson
            $table->boolean('is_published')->default(true);
            
            $table->timestamps();
            
            $table->index(['chapter_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};