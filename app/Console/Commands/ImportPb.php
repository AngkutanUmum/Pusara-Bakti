<?php

namespace App\Console\Commands;

use App\Import\ImportHasil;
use App\Import\LedgerImporter;
use App\Import\Reconciler;
use App\Import\RtSheetImporter;
use App\Models\Anggota;
use App\Models\ImportIssue;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\TarifIuran;
use App\Models\Wilayah;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Impor workbook lama sekaligus: wilayah dari config, sheet RT, buku kas, lalu rekonsiliasi dengan Resume dan saldo
 * penutup. Dijalankan ulang hanya MENAMBAH baris yang belum pernah diimpor; tidak mengubah, mengoreksi, atau menghapus
 * baris yang sudah ada. Wilayah dicocokkan dengan (rw, rt) saja.
 */
class ImportPb extends Command
{
    protected $signature = 'import:pb {path : Berkas workbook .xlsx}';

    protected $description = 'Impor workbook Pusara Bakti lama (anggota, iuran, buku kas) lalu rekonsiliasi';

    public function handle(): int
    {
        $path = $this->argument('path');
        if (! is_file($path)) {
            $this->error("Berkas tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        if (TarifIuran::count() === 0) {
            $this->call('db:seed', ['--class' => TarifIuranSeeder::class, '--force' => true]);
        }
        if (KasKategori::count() === 0) {
            $this->call('db:seed', ['--class' => KasKategoriSeeder::class, '--force' => true]);
        }

        $workbook = IOFactory::createReaderForFile($path)->listWorksheetNames($path);
        $total = new ImportHasil;
        $mulai = microtime(true);

        foreach (config('import.sheet_wilayah') as $sheet => $w) {
            // Dicari dengan (rw, rt) saja: nama boleh sudah diubah di aplikasi; nama config hanya dipakai saat membuat.
            $wilayah = Wilayah::where('rw', $w['rw'])->where('rt', $w['rt'])->orderBy('id')->first()
                ?? Wilayah::create(['rw' => $w['rw'], 'rt' => $w['rt'], 'nama' => $w['nama'], 'korwil_nama' => '']);
            if (! in_array($sheet, $workbook, true)) {
                $this->isuSheet($sheet, 'sheet_tidak_ada', "Sheet '{$sheet}' ada di config import.sheet_wilayah tetapi tidak ada di workbook; wilayah {$w['nama']} tanpa data impor.");

                continue;
            }
            $total = $this->lapor($sheet, (new RtSheetImporter)->impor($path, $sheet, $wilayah), $total);
        }

        foreach (config('import.sheet_kas') as $sheet) {
            if (! in_array($sheet, $workbook, true)) {
                $this->isuSheet($sheet, 'sheet_tidak_ada', "Sheet buku kas '{$sheet}' ada di config import.sheet_kas tetapi tidak ada di workbook.");

                continue;
            }
            $total = $this->lapor($sheet, (new LedgerImporter)->impor($path, $sheet), $total);
        }

        foreach (array_intersect(config('import.sheet_dilewati'), $workbook) as $sheet) {
            $this->isuSheet($sheet, 'sheet_dilewati', "Sheet '{$sheet}' sengaja tidak diimpor (config import.sheet_dilewati); "
                .'isinya tidak masuk aplikasi. Bila berisi data yang perlu (mis. THR), catat manual.');
        }

        $dikenal = [...array_keys(config('import.sheet_wilayah')), ...config('import.sheet_kas'), ...config('import.sheet_dilewati')];
        foreach (array_diff($workbook, $dikenal) as $sheet) {
            $this->isuSheet($sheet, 'sheet_tidak_dikenal', "Sheet '{$sheet}' tidak ada di config import (sheet_wilayah, sheet_kas, sheet_dilewati); tidak diimpor. Periksa apakah berisi data yang perlu.");
        }

        $reconciler = new Reconciler;
        $selisih = $reconciler->bandingkan($path);

        $this->newLine();
        $this->info('Ringkasan impor ('.round(microtime(true) - $mulai, 1).' detik, memori puncak '.round(memory_get_peak_usage(true) / 1048576).' MB)');
        $this->line('  Anggota: '.Anggota::count()." (baru {$total->anggota})");
        $this->line('  Pembayaran: '.Pembayaran::count()." (baru {$total->pembayaran})");
        $this->line('  Baris kas: '.KasTransaksi::count()." (baru {$total->kas})");
        $this->line("  Rekonsiliasi: {$selisih} selisih");
        foreach ($reconciler->catatan as $c) {
            $this->line("    {$c}");
        }
        $this->table(['Jenis isu', 'Jumlah', 'Belum selesai'], ImportIssue::query()
            ->selectRaw('jenis, COUNT(*) as jumlah, SUM(CASE WHEN selesai THEN 0 ELSE 1 END) as belum')
            ->groupBy('jenis')->orderBy('jenis')->get()
            ->map(fn ($r) => [$r->jenis, $r->jumlah, $r->belum])->all());

        return self::SUCCESS;
    }

    private function lapor(string $sheet, ImportHasil $h, ImportHasil $total): ImportHasil
    {
        $this->line(sprintf('  %-20s anggota +%d, pembayaran +%d, kas +%d, isu +%d', $sheet, $h->anggota, $h->pembayaran, $h->kas, $h->isu));

        return new ImportHasil($total->anggota + $h->anggota, $total->pembayaran + $h->pembayaran, $total->isu + $h->isu, $total->kas + $h->kas);
    }

    private function isuSheet(string $sheet, string $jenis, string $pesan): void
    {
        ImportIssue::firstOrCreate(['sheet' => $sheet, 'baris' => null, 'jenis' => $jenis, 'pesan' => $pesan]);
        $this->warn("  {$sheet}: {$pesan}");
    }
}
