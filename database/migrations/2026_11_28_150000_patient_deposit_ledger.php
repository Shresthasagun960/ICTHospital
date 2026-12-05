<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_deposit', function (Blueprint $table) {
            $table->string('reference', 30)->nullable()->unique();
            $table->unsignedInteger('patient_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('applied_amount', 12, 2)->default(0);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->string('method', 60)->nullable();
            $table->string('transaction_reference', 120)->nullable();
            $table->dateTime('received_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedInteger('branch_id')->nullable();
            $table->unsignedInteger('received_by')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'received_at']);
            $table->index('received_at');
            $table->index('method');
        });

        Schema::create('patient_deposit_transaction', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('patient_deposit_id');
            $table->unsignedInteger('patient_id');
            $table->string('type', 20);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->unsignedInteger('payment_id')->nullable();
            $table->unsignedInteger('invoice_payment_id')->nullable();
            $table->string('reference', 40)->unique();
            $table->string('method', 60)->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->unsignedInteger('branch_id')->nullable();
            $table->dateTime('created_at');

            $table->index(['patient_id', 'created_at']);
            $table->index(['type', 'created_at']);
            $table->index('payment_id');
            $table->foreign('patient_deposit_id')->references('id')->on('patient_deposit')->cascadeOnDelete();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_deposit_transaction');

        Schema::table('patient_deposit', function (Blueprint $table) {
            $table->dropIndex(['patient_id', 'received_at']);
            $table->dropIndex(['received_at']);
            $table->dropIndex(['method']);
            $table->dropUnique(['reference']);
            $table->dropColumn([
                'reference', 'patient_id', 'amount', 'applied_amount', 'refunded_amount', 'method',
                'transaction_reference', 'received_at', 'notes', 'branch_id', 'received_by', 'created_at', 'updated_at',
            ]);
        });
    }

    private function backfill(): void
    {
        DB::table('patient_deposit')->whereNull('reference')->orderBy('id')->each(function ($row) {
            $amount = is_numeric($row->deposited_amount) ? round((float) $row->deposited_amount, 2) : 0;
            $patientId = is_numeric($row->patient) ? (int) $row->patient : null;
            $reference = 'DEP-LEGACY-' . $row->id;

            DB::table('patient_deposit')->where('id', $row->id)->update([
                'reference' => $reference,
                'patient_id' => $patientId,
                'amount' => $amount,
                'method' => $row->deposit_type ?: null,
                'received_at' => strtotime((string) $row->date) ? date('Y-m-d H:i:s', strtotime((string) $row->date)) : now(),
            ]);

            if ($patientId && $amount > 0) {
                DB::table('patient_deposit_transaction')->insert([
                    'patient_deposit_id' => $row->id,
                    'patient_id' => $patientId,
                    'type' => 'deposit',
                    'amount' => $amount,
                    'balance_after' => $amount,
                    'reference' => $reference,
                    'method' => $row->deposit_type ?: null,
                    'reason' => 'Carried over from the legacy deposit table',
                    'created_at' => now(),
                ]);
            }
        });
    }
};
