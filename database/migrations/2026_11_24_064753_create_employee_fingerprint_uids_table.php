
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_fingerprint_uids', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')
                ->constrained('employees')
                ->cascadeOnDelete();

            $table->string('device_name', 100);

            $table->string('device_uid', 50);

            $table->timestamps();

            // Satu UID dalam satu mesin hanya boleh
            // dimiliki oleh satu pegawai.
            $table->unique(
                ['device_name', 'device_uid'],
                'unique_device_uid'
            );

            // Satu pegawai tidak boleh memiliki
            // UID ganda pada mesin yang sama.
            $table->unique(
                ['employee_id', 'device_name'],
                'unique_employee_device'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_fingerprint_uids');
    }
};
