<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_feedback', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('appointment_id')->unique();
            $table->unsignedInteger('patient_id');
            $table->unsignedInteger('doctor_id')->nullable();
            $table->string('department', 100)->nullable();
            $table->unsignedInteger('branch_id')->nullable();
            $table->unsignedTinyInteger('overall_rating');
            $table->unsignedTinyInteger('doctor_rating')->nullable();
            $table->unsignedTinyInteger('staff_rating')->nullable();
            $table->unsignedTinyInteger('waiting_rating')->nullable();
            $table->text('comments')->nullable();
            $table->string('status', 20)->default('new');
            $table->boolean('needs_attention')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->string('moderation_note', 500)->nullable();
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['doctor_id', 'created_at']);
            $table->index(['status', 'needs_attention']);
            $table->index('created_at');
            $table->foreign('appointment_id')->references('id')->on('appointment')->cascadeOnDelete();
            $table->foreign('patient_id')->references('id')->on('patient')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_feedback');
    }
};
