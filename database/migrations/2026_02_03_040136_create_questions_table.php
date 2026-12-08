<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->onDelete('cascade');
            
            // Question Content
            $table->enum('type', ['multiple_choice', 'true_false', 'short_answer']);
            $table->text('question_text');
            $table->text('explanation')->nullable(); // Shown after answer
            $table->string('image')->nullable(); // Question image
            
            // Scoring
            $table->integer('points')->default(1);
            $table->integer('order')->default(0);
            
            // Options (for MCQ and True/False)
            $table->json('options')->nullable(); // Array of options
            $table->json('correct_answers')->nullable(); // Array of correct answer(s)
            
            // For short answer
            $table->text('sample_answer')->nullable();
            
            $table->timestamps();
            
            $table->index(['quiz_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};