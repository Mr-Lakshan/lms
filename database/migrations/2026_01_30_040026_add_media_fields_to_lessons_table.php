<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * This migration adds new media upload fields to the existing lessons table
     * while preserving the existing 'attachment' field for backward compatibility.
     */
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            // 🆕 PDF file path (separate from attachment for dedicated PDF lessons)
            $table->string('pdf_file')->nullable()->after('attachment');
            
            // 🆕 Video file path (for uploaded videos, separate from video_url)
            $table->string('video_file')->nullable()->after('pdf_file');
            
            // 🆕 Images (multiple images as JSON array)
            $table->json('images')->nullable()->after('video_file');
            
            // 🆕 File sizes for tracking storage (in KB)
            $table->integer('pdf_size')->nullable()->after('images');
            $table->integer('video_size')->nullable()->after('pdf_size');
            $table->integer('images_size')->nullable()->after('video_size');
            
            // 🆕 Add index on content_type for faster filtering
            $table->index('content_type');
            
            // 🆕 Add index on is_published for faster filtering
            $table->index('is_published');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            // Drop indexes first
            $table->dropIndex(['content_type']);
            $table->dropIndex(['is_published']);
            
            // Drop columns
            $table->dropColumn([
                'pdf_file',
                'video_file',
                'images',
                'pdf_size',
                'video_size',
                'images_size'
            ]);
        });
    }
};