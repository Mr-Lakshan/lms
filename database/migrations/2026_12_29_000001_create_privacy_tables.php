<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 14.1 (part 2): encrypted phone numbers, account deletion requests (GDPR)
 * and a privacy policy link per organization.
 *
 * DATETIME (not TIMESTAMP) and existence checks, so it is safe on MySQL servers with
 * explicit_defaults_for_timestamp=OFF and can be run again after a failed attempt.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Phone numbers: encrypted values are long, so the column becomes TEXT.
        Schema::table('users', function (Blueprint $table) {
            $table->text('phone')->nullable()->change();
        });
        DB::table('users')->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                if ($this->isEncrypted($user->phone)) {
                    continue; // already done by an earlier run
                }
                DB::table('users')->where('id', $user->id)->update(['phone' => Crypt::encryptString($user->phone)]);
            }
        });

        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'privacy_policy_url')) {
                $table->string('privacy_policy_url', 500)->nullable();
            }
        });

        if (! Schema::hasTable('deletion_requests')) {
            Schema::create('deletion_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('reason', 1000)->nullable();
                $table->string('status', 12)->default('pending');   // pending | approved | rejected | cancelled
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('decided_at')->nullable();
                $table->string('note', 1000)->nullable();            // admin's reason when rejecting
                $table->timestamps();

                $table->index(['organization_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_requests');
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('privacy_policy_url'));

        DB::table('users')->whereNotNull('phone')->orderBy('id')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                if ($this->isEncrypted($user->phone)) {
                    DB::table('users')->where('id', $user->id)->update(['phone' => Crypt::decryptString($user->phone)]);
                }
            }
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->change();
        });
    }

    private function isEncrypted(?string $value): bool
    {
        try {
            Crypt::decryptString((string) $value);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
};
