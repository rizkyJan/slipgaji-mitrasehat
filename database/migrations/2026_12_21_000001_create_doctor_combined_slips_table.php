<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('doctor_combined_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->index();
            $table->string('period', 7);
            $table->string('slip_number', 64)->nullable()->unique();
            $table->longText('source_snapshot');
            $table->unsignedBigInteger('gross_total');
            $table->unsignedBigInteger('deduction_total');
            $table->unsignedBigInteger('pph21_total');
            $table->unsignedBigInteger('net_total');
            $table->unsignedBigInteger('cash_total');
            $table->unsignedBigInteger('transfer_total');
            $table->char('signature', 64)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->unique(['employee_id', 'period'], 'combined_employee_period_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_combined_slips');
    }
};
