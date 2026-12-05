<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_notification', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('appointment_id');
            $table->unsignedInteger('patient_id')->nullable();
            $table->string('type', 20);
            $table->unsignedInteger('offset_minutes')->default(0);
            $table->string('channel', 10);
            $table->dateTime('appointment_start');
            $table->string('recipient', 191)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->string('provider_reference', 191)->nullable();
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['appointment_id', 'type', 'offset_minutes', 'channel', 'appointment_start'], 'appt_notification_once');
            $table->index(['status', 'next_attempt_at']);
            $table->index('created_at');
            $table->foreign('appointment_id')->references('id')->on('appointment')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_notification');
    }
};
