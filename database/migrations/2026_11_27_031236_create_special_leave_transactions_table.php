
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_leave_transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_special_leave_id')
                ->constrained('employee_special_leaves')
                ->cascadeOnDelete();

            $table->foreignId('attendance_permission_id')
                ->constrained('attendance_permissions')
                ->cascadeOnDelete();

            $table->enum('type', ['debit', 'credit']);

            $table->unsignedSmallInteger('days');

            $table->string('description')->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(
                ['attendance_permission_id', 'type'],
                'special_leave_permission_type_unique'
            );

            $table->index(
                ['employee_special_leave_id', 'type'],
                'special_leave_balance_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('special_leave_transactions');
    }
};
