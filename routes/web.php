<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Bpbd\CatatanRiwayatController;
use App\Http\Controllers\Bpbd\DaftarPenetapanController;
use App\Http\Controllers\Bpbd\DashboardController as BpbdDashboardController;
use App\Http\Controllers\Bpbd\DetailPenetapanController;
use App\Http\Controllers\Bpbd\DiverifikasiLaporanController;
use App\Http\Controllers\Bpbd\KelolaPenetapanController;
use App\Http\Controllers\Bpbd\PenetapanBantuanController;
use App\Http\Controllers\Bpbd\PenyelesaianBantuanController;
use App\Http\Controllers\Bpbd\PetaKrisisController;
use App\Http\Controllers\Bpbd\StatusLaporanController;
use App\Http\Controllers\Bpbd\VerifikasiBantuanController;
use App\Http\Controllers\Rt\DashboardController as RtDashboardController;
use App\Http\Controllers\Rt\LaporanController;
use App\Http\Controllers\Rt\PenerimaanLaporanController;
use App\Http\Controllers\Bpbd\PengirimanTerverifikasiController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Tidak ada registrasi. Akun BPBD dan Ketua RT dibuat lewat UserSeeder.

Route::get('/', function () {
    return redirect(LoginController::dashboardUrl(Auth::user()) ?? route('login'));
});

// Autentikasi
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])
    ->middleware('throttle:6,1')
    ->name('login.attempt');
Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// BPBD (hanya akun dengan role bpbd)
Route::middleware(['auth', EnsureRole::class . ':bpbd'])
    ->prefix('bpbd')
    ->name('bpbd.')
    ->group(function () {
        Route::get('/', [BpbdDashboardController::class, 'index'])->name('dashboard');
        Route::get('/laporan', [PenetapanBantuanController::class, 'index'])->name('laporan.index');
        Route::get('/peta', [PetaKrisisController::class, 'index'])->name('peta.index');
        Route::post('/penetapan', [PenetapanBantuanController::class, 'store'])->name('penetapan.store');
        Route::get('/penetapan', [DaftarPenetapanController::class, 'index'])->name('penetapan.index');
        Route::get('/penetapan/{penetapan}', [DetailPenetapanController::class, 'show'])->whereNumber('penetapan')->name('penetapan.show');
        Route::post('/penetapan/{penetapan}/verifikasi', [VerifikasiBantuanController::class, 'store'])->whereNumber('penetapan')->name('penetapan.verifikasi');

        // PBI-28: Daftar pengiriman terverifikasi
        Route::get('/pengiriman-terverifikasi', [
        PengirimanTerverifikasiController::class,'index'])->name('pengiriman.index');
        // PBI-28: Detail pengiriman terverifikasi
        Route::get('/pengiriman-terverifikasi/{penetapan}', [PengirimanTerverifikasiController::class,'show'])->whereNumber('penetapan')->name('pengiriman.show');
        
        // PBI-24: ubah atau batalkan penetapan bantuan
        Route::put('/penetapan/{penetapan}', [KelolaPenetapanController::class, 'update'])->whereNumber('penetapan')->name('penetapan.update');
        Route::post('/penetapan/{penetapan}/batal', [KelolaPenetapanController::class, 'cancel'])->whereNumber('penetapan')->name('penetapan.batal');

        
        // PBI-28: daftar dan detail pengiriman bantuan yang sudah diverifikasi
        Route::get('/pengiriman-terverifikasi', [\App\Http\Controllers\Bpbd\PengirimanTerverifikasiController::class, 'index'])->name('pengiriman.index');
        Route::get('/pengiriman-terverifikasi/{penetapan}', [\App\Http\Controllers\Bpbd\PengirimanTerverifikasiController::class, 'show'])->whereNumber('penetapan')->name('pengiriman.show');

        // PBI-29: unduh hasil verifikasi pengiriman dalam PDF
        Route::get('/pengiriman-terverifikasi/{penetapan}/pdf', [\App\Http\Controllers\Bpbd\UnduhHasilVerifikasiController::class, 'unduh'])->whereNumber('penetapan')->name('pengiriman.pdf');

        // PBI-30: rekap pengiriman per petugas dan wilayah
        Route::get('/pengiriman-terverifikasi/rekap', [\App\Http\Controllers\Bpbd\RekapPengirimanController::class, 'index'])->name('pengiriman.rekap');

        // PBI-32: tandai bantuan selesai disalurkan (laporan menjadi Selesai)
        Route::post('/penetapan/{penetapan}/selesai', [PenyelesaianBantuanController::class, 'store'])->whereNumber('penetapan')->name('penetapan.selesai');
        
        // PBI-31: pengecekan lapangan lalu penandaan laporan Diverifikasi
        Route::post('/penetapan/{penetapan}/diverifikasi-laporan', [DiverifikasiLaporanController::class, 'store'])->whereNumber('penetapan')->name('penetapan.diverifikasi-laporan');

        // PBI-33: ubah status laporan (hanya urutan Menunggu → Diverifikasi → Selesai)
        Route::patch('/laporan/{laporan}/status', [StatusLaporanController::class, 'update'])
            ->name('laporan.status.update');
                    // PBI-36: tambah/ubah catatan pada entri riwayat status
        Route::patch('/riwayat/{riwayat}/catatan', [CatatanRiwayatController::class, 'update'])
            ->whereNumber('riwayat')
            ->name('riwayat.catatan.update');
    });

// RT (hanya akun dengan role rt)
Route::middleware(['auth', EnsureRole::class . ':rt'])
    ->prefix('rt')
    ->name('rt.')
    ->group(function () {
        Route::get('/', [RtDashboardController::class, 'index'])->name('dashboard');
        Route::get('/notifikasi', \App\Http\Controllers\Rt\DaftarNotifikasiController::class . '@index')->name('notifikasi.index');
        Route::patch('/notifikasi/{id}/baca', [\App\Http\Controllers\Rt\StatusBacaNotifikasiController::class, 'tandaiDibaca'])
            ->whereNumber('id')->name('notifikasi.baca');
        Route::patch('/notifikasi/{id}/belum-baca', [\App\Http\Controllers\Rt\StatusBacaNotifikasiController::class, 'tandaiBelumDibaca'])
            ->whereNumber('id')->name('notifikasi.belum-baca');
            Route::get('/notifikasi/{id}/buka', [\App\Http\Controllers\Rt\BukaLaporanNotifikasiController::class, 'buka'])
            ->whereNumber('id')->name('notifikasi.buka');
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/buat', [LaporanController::class, 'create'])->name('laporan.create');
        Route::post('/laporan', [LaporanController::class, 'store'])->name('laporan.store');
        Route::post('/laporan/terima', [PenerimaanLaporanController::class, 'store'])->name('laporan.terima');
        Route::get('/laporan/{laporan:kode}', [LaporanController::class, 'show'])->name('laporan.show');
    });