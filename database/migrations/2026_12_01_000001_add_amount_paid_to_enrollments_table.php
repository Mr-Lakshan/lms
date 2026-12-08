<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revenue tracking: each enrollment keeps the amount charged for it.
 * New enrollments copy the course price at that moment; admins can change it
 * (discounts, scholarships). A payment gateway can write to the same column later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->decimal('amount_paid', 10, 2)->default(0)->after('enrolled_by');
            $table->index(['enrolled_at']);
        });

        // Existing enrollments: use the course's current price.
        DB::table('enrollments')
            ->whereIn('course_id', DB::table('courses')->where('price', '>', 0)->pluck('id'))
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                $prices = DB::table('courses')->whereIn('id', $rows->pluck('course_id')->unique())->pluck('price', 'id');
                foreach ($rows as $row) {
                    DB::table('enrollments')->where('id', $row->id)->update(['amount_paid' => $prices[$row->course_id] ?? 0]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropIndex(['enrolled_at']);
            $table->dropColumn('amount_paid');
        });
    }
};
