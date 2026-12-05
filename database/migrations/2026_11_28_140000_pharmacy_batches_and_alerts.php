<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicine', function (Blueprint $table) {
            $table->unsignedInteger('reorder_level')->default(0);
        });

        Schema::create('medicine_batch', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('medicine_id');
            $table->string('batch_no', 60);
            $table->date('manufactured_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->unsignedInteger('quantity_received')->default(0);
            $table->unsignedInteger('quantity_available')->default(0);
            $table->decimal('cost_price', 12, 2)->nullable();
            $table->string('supplier', 120)->nullable();
            $table->date('received_on')->nullable();
            $table->unsignedInteger('received_by')->nullable();
            $table->timestamps();

            $table->unique(['medicine_id', 'batch_no']);
            $table->index(['medicine_id', 'expires_on']);
            $table->index('expires_on');
            $table->foreign('medicine_id')->references('id')->on('medicine')->cascadeOnDelete();
        });

        Schema::create('pharmacy_sale_item_batch', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('pharmacy_sale_item_id');
            $table->unsignedInteger('medicine_batch_id');
            $table->unsignedInteger('quantity');

            $table->index('pharmacy_sale_item_id');
            $table->foreign('medicine_batch_id')->references('id')->on('medicine_batch');
        });

        Schema::create('stock_movement', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('medicine_id');
            $table->unsignedInteger('medicine_batch_id')->nullable();
            $table->string('type', 20);
            $table->integer('quantity');
            $table->integer('balance_after');
            $table->string('reference_type', 40)->nullable();
            $table->unsignedInteger('reference_id')->nullable();
            $table->string('reason', 255)->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->dateTime('created_at');

            $table->index(['medicine_id', 'created_at']);
            $table->index(['type', 'created_at']);
            $table->foreign('medicine_id')->references('id')->on('medicine')->cascadeOnDelete();
        });

        Schema::create('pharmacy_alert', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type', 20);
            $table->unsignedInteger('medicine_id');
            $table->unsignedInteger('medicine_batch_id')->nullable();
            $table->string('active_key', 80)->nullable()->unique();
            $table->string('message', 255);
            $table->integer('quantity')->nullable();
            $table->integer('threshold')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('open');
            $table->dateTime('first_detected_at');
            $table->dateTime('last_detected_at');
            $table->unsignedInteger('acknowledged_by')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->string('acknowledgement_note', 255)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->foreign('medicine_id')->references('id')->on('medicine')->cascadeOnDelete();
        });

        $this->openingBatches();
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_alert');
        Schema::dropIfExists('stock_movement');
        Schema::dropIfExists('pharmacy_sale_item_batch');
        Schema::dropIfExists('medicine_batch');

        Schema::table('medicine', function (Blueprint $table) {
            $table->dropColumn('reorder_level');
        });
    }

    private function openingBatches(): void
    {
        $now = now();

        DB::table('medicine')->where('quantity', '>', 0)->orderBy('id')->each(function ($medicine) use ($now) {
            $expires = null;
            if (! empty($medicine->e_date)) {
                try {
                    $expires = Carbon::parse($medicine->e_date)->toDateString();
                } catch (\Throwable $e) {
                    $expires = null;
                }
            }

            $batchId = DB::table('medicine_batch')->insertGetId([
                'medicine_id' => $medicine->id,
                'batch_no' => 'OPENING',
                'expires_on' => $expires,
                'quantity_received' => (int) $medicine->quantity,
                'quantity_available' => (int) $medicine->quantity,
                'received_on' => $now->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('stock_movement')->insert([
                'medicine_id' => $medicine->id,
                'medicine_batch_id' => $batchId,
                'type' => 'opening',
                'quantity' => (int) $medicine->quantity,
                'balance_after' => (int) $medicine->quantity,
                'reason' => 'Opening stock carried into batch tracking',
                'created_at' => $now,
            ]);
        });
    }
};
