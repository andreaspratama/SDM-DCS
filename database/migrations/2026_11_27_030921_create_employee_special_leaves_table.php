<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_special_leaves', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')
                ->constrained('employees')
                ->cascadeOnDelete();

            $table->foreignId('leave_period_id')
                ->constrained('leave_periods')
                ->cascadeOnDelete();

            $table->unsignedSmallInteger('allowance_days')->default(3);

            $table->timestamps();

            $table->unique(
                ['employee_id', 'leave_period_id'],
                'employee_special_leave_employee_period_unique'
            );

            $table->index('leave_period_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_special_leaves');
    }
};
