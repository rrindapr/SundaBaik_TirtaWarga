<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PBI-36: catatan petugas BPBD pada entri riwayat status (terpisah dari keterangan otomatis)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_status_laporan', function (Blueprint $table) {
            $table->text('catatan')->nullable()->after('keterangan');
            $table->string('catatan_oleh', 100)->nullable()->after('catatan');
            $table->timestamp('catatan_diubah_at')->nullable()->after('catatan_oleh');
        });
    }

    public function down(): void
    {
        Schema::table('log_status_laporan', function (Blueprint $table) {
            $table->dropColumn(['catatan', 'catatan_oleh', 'catatan_diubah_at']);
        });
    }
};