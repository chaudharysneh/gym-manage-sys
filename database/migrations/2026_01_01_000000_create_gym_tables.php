<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('duration_value');
            $table->string('duration_unit');
            $table->decimal('price', 10, 2);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('member_code')->unique();
            $table->string('full_name')->index();
            $table->string('mobile_number')->index();
            $table->string('email')->nullable();
            $table->string('gender')->nullable();
            $table->date('joining_date');
            $table->text('notes')->nullable();
            $table->boolean('messaging_consent')->default(false);
            $table->timestamp('messaging_consent_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained();
            $table->foreignId('membership_plan_id')->constrained();
            $table->foreignId('previous_membership_id')->nullable()->constrained('memberships');
            $table->string('plan_name_snapshot');
            $table->unsignedInteger('duration_value_snapshot');
            $table->string('duration_unit_snapshot');
            $table->date('start_date')->index();
            $table->date('expiry_date')->index();
            $table->decimal('agreed_fees', 10, 2);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->uuid('submission_key')->unique();
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_code')->unique();
            $table->foreignId('member_id')->constrained();
            $table->foreignId('membership_id')->constrained();
            $table->decimal('amount', 10, 2);
            $table->string('payment_method');
            $table->date('payment_date')->index();
            $table->string('transaction_reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->text('void_reason')->nullable();
            $table->uuid('submission_key')->unique();
            $table->timestamps();
        });
        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained();
            $table->foreignId('membership_id')->constrained();
            $table->string('reminder_type');
            $table->string('channel');
            $table->timestamp('scheduled_at')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('status')->index();
            $table->text('message_content');
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('idempotency_key')->unique();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['settings', 'reminder_logs', 'payments', 'memberships', 'members', 'membership_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
