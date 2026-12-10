<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PBI-31: hasil pengecekan lapangan sebelum laporan ditandai Diverifikasi.
// Satu laporan hanya punya satu pengecekan (unique pada laporan_id).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspeksi_lapangan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('laporan_id')->unique()->constrained('laporan_paceklik')->cascadeOnDelete();
            $table->foreignId('penetapan_id')->constrained('penetapan_bantuan')->restrictOnDelete();
            $table->string('kondisi_akses', 30);
            $table->boolean('alamat_sesuai');
            $table->boolean('jumlah_kk_sesuai');
            $table->text('catatan');
            $table->string('petugas', 100);
            $table->dateTime('diperiksa_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspeksi_lapangan');
    }
};