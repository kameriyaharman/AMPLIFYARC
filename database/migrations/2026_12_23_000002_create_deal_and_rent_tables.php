<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Columns shared by every money-received or money-paid table. `idem_key` blocks double submission. */
    private function paymentColumns(Blueprint $t): void
    {
        $t->decimal('amount', 14, 2);
        $t->date('paid_on')->index();
        $t->string('method', 20);
        $t->string('reference', 120)->nullable();
        $t->string('remarks', 500)->nullable();
        $t->string('idem_key', 64)->unique();
        $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->timestamp('voided_at')->nullable();
        $t->string('void_reason')->nullable();
        $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
        $t->timestamps();
    }

    public function up(): void
    {
        Schema::create('deals', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->string('type', 10)->index(); // sale, rent
            $t->foreignId('property_id')->nullable()->constrained();
            $t->string('property_title');
            $t->string('property_address', 500)->nullable();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('owner_id')->constrained('customers'); // seller or property owner
            $t->foreignId('client_id')->constrained('customers'); // buyer or tenant
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('stage', 30)->default('negotiation')->index();
            $t->string('approval', 20)->default('draft')->index(); // draft, pending, confirmed, rejected, cancelled
            $t->string('approval_note')->nullable();
            $t->decimal('asking_price', 14, 2)->nullable();
            $t->decimal('negotiated_price', 14, 2)->nullable();
            $t->decimal('final_price', 14, 2)->nullable();
            $t->decimal('token_amount', 14, 2)->nullable();
            $t->date('sale_date')->nullable();
            $t->date('registration_date')->nullable();
            $t->decimal('monthly_rent', 14, 2)->nullable();
            $t->decimal('deposit', 14, 2)->nullable();
            $t->decimal('maintenance', 14, 2)->nullable();
            $t->date('start_date')->nullable();
            $t->unsignedSmallInteger('duration_months')->nullable(); // null means no fixed duration
            $t->date('end_date')->nullable();
            $t->date('first_due_date')->nullable();
            $t->unsignedTinyInteger('due_day')->nullable();
            $t->unsignedSmallInteger('paid_months')->default(0);
            $t->boolean('manage_rent')->default(false);
            $t->string('fee_type', 10)->nullable(); // percent, fixed
            $t->decimal('fee_value', 14, 2)->nullable();
            $t->decimal('deal_value', 14, 2)->default(0);
            $t->string('client_brokerage_type', 20);
            $t->decimal('client_brokerage_value', 14, 2)->nullable();
            $t->decimal('client_brokerage', 14, 2)->default(0);
            $t->string('owner_brokerage_type', 20);
            $t->decimal('owner_brokerage_value', 14, 2)->nullable();
            $t->decimal('owner_brokerage', 14, 2)->default(0);
            $t->string('commission_type', 20)->nullable(); // set only for a deal-specific commission
            $t->decimal('commission_percent', 6, 2)->nullable();
            $t->decimal('commission_fixed', 14, 2)->nullable();
            $t->text('remarks')->nullable();
            $t->string('lost_reason')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('confirmed_at')->nullable()->index();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('idem_key', 64)->unique();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('brokerages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deal_id')->constrained();
            $t->string('party', 10); // buyer, seller, tenant, owner
            $t->foreignId('customer_id')->constrained();
            $t->decimal('amount', 14, 2);
            $t->decimal('received', 14, 2)->default(0);
            $t->string('status', 20)->default('pending')->index(); // pending, partial, paid, waived, cancelled
            $t->timestamps();
            $t->unique(['deal_id', 'party']);
        });

        Schema::create('brokerage_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brokerage_id')->constrained();
            $this->paymentColumns($t);
        });

        Schema::create('commissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deal_id')->unique()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('type', 20);
            $t->decimal('percent', 6, 2)->nullable();
            $t->decimal('fixed', 14, 2)->nullable();
            $t->decimal('expected', 14, 2);
            $t->decimal('earned', 14, 2)->default(0);
            $t->decimal('paid', 14, 2)->default(0);
            $t->boolean('is_cancelled')->default(false);
            $t->timestamps();
        });

        Schema::create('commission_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('commission_id')->constrained();
            $this->paymentColumns($t);
        });

        Schema::create('tenancies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->foreignId('deal_id')->nullable()->constrained();
            $t->foreignId('previous_id')->nullable()->unique()->constrained('tenancies');
            $t->foreignId('property_id')->nullable()->constrained();
            $t->string('property_title');
            $t->string('property_address', 500)->nullable();
            $t->foreignId('owner_id')->constrained('customers');
            $t->foreignId('tenant_id')->constrained('customers');
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('monthly_rent', 14, 2);
            $t->decimal('maintenance', 14, 2)->default(0);
            $t->decimal('deposit', 14, 2)->default(0);
            $t->date('start_date');
            $t->unsignedSmallInteger('duration_months')->nullable();
            $t->date('end_date')->nullable()->index();
            $t->date('first_due_date');
            $t->unsignedTinyInteger('due_day');
            $t->boolean('manage_rent')->default(false);
            $t->string('fee_type', 10)->nullable();
            $t->decimal('fee_value', 14, 2)->nullable();
            $t->string('status', 20)->default('active')->index(); // active, renewed, vacated, cancelled
            $t->string('kyc_status', 20)->default('pending');
            $t->string('police_verification', 20)->default('pending');
            $t->json('reminder_days')->nullable();
            $t->boolean('reminders_enabled')->default(true);
            $t->timestamp('expiry_alerted_at')->nullable();
            $t->date('vacated_on')->nullable();
            $t->json('settlement')->nullable();
            $t->text('vacate_remarks')->nullable();
            $t->text('remarks')->nullable();
            $t->timestamps();
        });

        Schema::create('deposit_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenancy_id')->constrained();
            $t->string('type', 20); // received, refund, damage, rent_adjusted, transferred_in, transferred_out
            $this->paymentColumns($t);
        });

        Schema::create('rent_dues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenancy_id')->constrained();
            $t->date('period_start');
            $t->date('due_date')->index();
            $t->decimal('rent', 14, 2);
            $t->decimal('maintenance', 14, 2)->default(0);
            $t->decimal('amount', 14, 2);
            $t->decimal('paid', 14, 2)->default(0);
            $t->string('status', 20)->default('pending')->index(); // pending, partial, paid, prior, cancelled
            $t->date('paid_on')->nullable();
            $t->timestamps();
            $t->unique(['tenancy_id', 'period_start']);
        });

        Schema::create('rent_payments', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_no', 20)->nullable()->unique();
            $t->foreignId('tenancy_id')->constrained();
            $this->paymentColumns($t);
        });

        Schema::create('rent_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rent_payment_id')->constrained();
            $t->foreignId('rent_due_id')->constrained();
            $t->decimal('amount', 14, 2);
            $t->decimal('fee', 14, 2)->default(0); // management income earned on this amount
            $t->unique(['rent_payment_id', 'rent_due_id']);
        });

        Schema::create('payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rent_due_id')->unique()->constrained();
            $t->foreignId('tenancy_id')->constrained();
            $t->foreignId('owner_id')->constrained('customers');
            $t->decimal('collected', 14, 2)->default(0);
            $t->decimal('fee', 14, 2)->default(0);
            $t->decimal('deductions', 14, 2)->default(0);
            $t->string('deduction_note')->nullable();
            $t->decimal('net', 14, 2)->default(0);
            $t->decimal('paid', 14, 2)->default(0);
            $t->string('status', 20)->default('pending')->index(); // pending, partial, paid
            $t->timestamps();
        });

        Schema::create('payout_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payout_id')->constrained();
            $this->paymentColumns($t);
        });

        Schema::create('reminder_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenancy_id')->constrained();
            $t->foreignId('rent_due_id')->nullable()->constrained();
            $t->string('channel', 20); // whatsapp_api, whatsapp_link, in_app
            $t->string('dedupe_key', 120)->nullable()->unique();
            $t->string('status', 20);
            $t->text('message');
            $t->string('error', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->morphs('documentable');
            $t->string('kind', 30);
            $t->string('name');
            $t->string('path');
            $t->string('mime', 120)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 40);
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('label')->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->index();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'audit_logs', 'documents', 'reminder_logs', 'payout_payments', 'payouts', 'rent_allocations', 'rent_payments', 'rent_dues', 'deposit_transactions', 'tenancies', 'commission_payments', 'commissions', 'brokerage_payments', 'brokerages', 'deals'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
