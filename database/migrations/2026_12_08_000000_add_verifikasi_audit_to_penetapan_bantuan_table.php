<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PBI-27: mencatat waktu verifikasi dan nama petugas verifikasi pada penetapan bantuan
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penetapan_bantuan', function (Blueprint $table) {
            $table->dateTime('diverifikasi_at')->nullable()->after('status_bantuan');
            $table->string('petugas_verifikasi', 100)->nullable()->after('diverifikasi_at');
        });
    }

    public function down(): void
    {
        Schema::table('penetapan_bantuan', function (Blueprint $table) {
            $table->dropColumn(['diverifikasi_at', 'petugas_verifikasi']);
        });
    }
};