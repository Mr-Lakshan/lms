<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            
            // Attempt Info
            $table->integer('attempt_number')->default(1);
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            
            // Scoring
            $table->integer('score')->nullable(); // Total points earned
            $table->integer('max_score')->nullable(); // Total possible points
            $table->decimal('percentage', 5, 2)->nullable(); // Score percentage
            $table->boolean('passed')->nullable();
            
            // Answers (JSON)
            $table->json('answers')->nullable(); // User's answers
            
            // Status
            $table->enum('status', ['in_progress', 'completed', 'graded'])->default('in_progress');
            
            $table->timestamps();
            
            $table->index(['quiz_id', 'user_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempts');
    }
};