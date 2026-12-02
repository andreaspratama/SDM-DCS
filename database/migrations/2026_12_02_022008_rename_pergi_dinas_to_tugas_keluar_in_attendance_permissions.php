<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('attendance_permissions')
            ->where('type', 'Pergi Dinas')
            ->update([
                'type' => 'Tugas Keluar',
            ]);
    }

    public function down(): void
    {
        DB::table('attendance_permissions')
            ->where('type', 'Tugas Keluar')
            ->update([
                'type' => 'Pergi Dinas',
            ]);
    }
};