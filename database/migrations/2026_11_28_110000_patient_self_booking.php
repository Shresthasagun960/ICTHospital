<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment', function (Blueprint $table) {
            $table->string('booking_reference', 20)->nullable()->unique();
            $table->string('source', 20)->default('staff');
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->unsignedSmallInteger('reschedule_count')->default(0);
            $table->index('source');
            $table->index('status');
        });

        \Illuminate\Support\Facades\DB::table('appointment')->whereNull('booking_reference')->orderBy('id')->each(function ($row) {
            \Illuminate\Support\Facades\DB::table('appointment')->where('id', $row->id)->update(['booking_reference' => 'BK-' . str_pad((string) $row->id, 7, '0', STR_PAD_LEFT)]);
        });

        Schema::create('patient_account', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('patient_id')->unique();
            $table->string('email', 191)->unique();
            $table->string('phone', 40)->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
            $table->foreign('patient_id')->references('id')->on('patient')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_account');

        Schema::table('appointment', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropIndex(['status']);
            $table->dropUnique(['booking_reference']);
            $table->dropColumn(['booking_reference', 'source', 'cancelled_at', 'cancellation_reason', 'reschedule_count']);
        });
    }
};
