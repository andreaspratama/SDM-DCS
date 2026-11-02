<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_annual_leaves', function (Blueprint $table) {
            $table->boolean('works_during_school_holidays')
                ->default(false)
                ->after('is_eligible');

            // Jatah default untuk hak cuti baru menjadi 17 hari.
            // Data jatah pegawai yang sudah ada tidak diubah.
            $table->unsignedSmallInteger('allowance_days')
                ->default(17)
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('employee_annual_leaves', function (Blueprint $table) {
            $table->dropColumn('works_during_school_holidays');

            $table->unsignedSmallInteger('allowance_days')
                ->default(12)
                ->change();
        });
    }
};