<?php

use App\Http\Controllers\LaporanKeuanganController;
use App\Http\Controllers\RekapKasusController;
use App\Models\KasTransaksi;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::view('/', 'pilih-masuk');

Route::middleware(['web', Authenticate::class, 'can:bisaLihatLaporan'])->prefix('laporan/keuangan')->group(function () {
    Route::get('excel', [LaporanKeuanganController::class, 'excel'])->name('laporan.keuangan.excel');
    Route::get('pdf', [LaporanKeuanganController::class, 'pdf'])->name('laporan.keuangan.pdf');
});

Route::middleware(['web', Authenticate::class, 'can:bisaLihatLaporan'])->prefix('laporan/kasus')->group(function () {
    Route::get('excel', [RekapKasusController::class, 'excel'])->name('laporan.kasus.excel');
    Route::get('pdf', [RekapKasusController::class, 'pdf'])->name('laporan.kasus.pdf');
});

// Bukti uang (foto/PDF) hanya untuk pengurus yang masuk; berkas disimpan privat di disk local.
Route::middleware(['web', Authenticate::class])->get('bukti-kas/{kasTransaksi}', function (KasTransaksi $kasTransaksi) {
    abort_unless(filled($kasTransaksi->bukti) && Storage::disk('local')->exists($kasTransaksi->bukti), 404);

    return Storage::disk('local')->response($kasTransaksi->bukti);
})->name('bukti-kas');

// Tombol "Lanjutkan" pada peringatan sesi: permintaan apa pun memperbarui waktu aktivitas sesi.
Route::get('sesi/perpanjang', fn () => response()->noContent())->name('sesi.perpanjang');
