<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13.3 Payments: paid courses, student subscription plans, payments through
 * Razorpay or Stripe (each organization's own account), invoices and refunds.
 *
 * Dates use DATETIME (not TIMESTAMP) so MySQL servers with explicit_defaults_for_timestamp=OFF
 * don't add invalid defaults or ON UPDATE CURRENT_TIMESTAMP. Every step checks first, so the
 * migration can be run again after an earlier attempt stopped half way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'currency')) {
                $table->string('currency', 3)->nullable();               // null = platform default (INR)
            }
            if (! Schema::hasColumn('organizations', 'payment_gateway')) {
                $table->string('payment_gateway', 20)->nullable();       // razorpay | stripe | null (off)
            }
            if (! Schema::hasColumn('organizations', 'payment_settings')) {
                $table->text('payment_settings')->nullable();            // encrypted JSON: keys + invoice details
            }
        });

        if (! Schema::hasTable('subscription_plans')) Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedTinyInteger('interval_months')->default(1);   // 1, 3, 6, 12
            $table->string('access', 10)->default('all');                 // all | selected
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        if (! Schema::hasTable('subscription_plan_course')) Schema::create('subscription_plan_course', function (Blueprint $table) {
            $table->foreignId('subscription_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->primary(['subscription_plan_id', 'course_id']);
        });

        if (! Schema::hasTable('subscriptions')) Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_name', 100);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ends_at']);
        });

        if (! Schema::hasTable('payments')) Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 10);                                  // course | plan
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('amount', 10, 2);                               // before tax
            $table->decimal('tax', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('currency', 3);
            $table->string('gateway', 20);
            $table->string('gateway_order_id')->nullable()->index();        // Razorpay order / Stripe checkout session
            $table->string('gateway_payment_id')->nullable();               // Razorpay payment / Stripe payment intent
            $table->string('status', 12)->default('pending');               // pending | paid | failed | refunded
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_id')->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'paid_at']);
        });

        if (! Schema::hasTable('invoices')) Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 40);
            $table->dateTime('issued_at');
            $table->json('data');                                           // seller, buyer, line items (snapshot)
            $table->decimal('subtotal', 10, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->string('currency', 3);
            $table->timestamps();

            $table->unique(['organization_id', 'number']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            if (! Schema::hasColumn('enrollments', 'payment_id')) {
                $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('enrollments', 'subscription_id')) {
                $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_id');
            $table->dropConstrainedForeignId('subscription_id');
        });
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plan_course');
        Schema::dropIfExists('subscription_plans');
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['currency', 'payment_gateway', 'payment_settings']);
        });
    }
};
