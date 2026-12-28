<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The columns every payment table has. `idem_key` blocks double submission. */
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
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->string('category', 80)->index();
            $this->paymentColumns($t);
        });

        Schema::create('advance_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $t->string('state', 20)->default('held')->index(); // held, adjusted, refunded
            $t->date('settled_on')->nullable();
            $t->string('settled_note')->nullable();
            $this->paymentColumns($t);
        });

        // Roles already in use keep every choice made in the app and only gain what is new.
        foreach (DB::table('roles')->get() as $role) {
            $now = json_decode($role->permissions, true) ?: [];
            $add = [];
            if (in_array('listings.view', $now, true)) {
                $add[] = 'listings.all';
            }
            if ($role->slug === 'accounts_executive') {
                array_push($add, 'expenses.view', 'expenses.record', 'advances.view', 'advances.record');
            }
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique([...$now, ...$add])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_payments');
        Schema::dropIfExists('expenses');
    }
};
