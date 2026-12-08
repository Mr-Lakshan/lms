<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->onDelete('cascade');
            $table->foreignId('question_id')->constrained()->onDelete('cascade');
            
            // Response
            $table->text('answer')->nullable(); // User's answer
            $table->json('selected_options')->nullable(); // For MCQ
            
            // Grading
            $table->boolean('is_correct')->nullable();
            $table->integer('points_earned')->default(0);
            $table->text('feedback')->nullable(); // Manual feedback for short answer
            
            $table->timestamps();
            
            $table->index('quiz_attempt_id');
            $table->index('question_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_responses');
    }
};