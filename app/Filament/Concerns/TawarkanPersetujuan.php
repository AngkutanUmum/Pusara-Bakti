<?php

namespace App\Filament\Concerns;

use App\Enums\JenisPersetujuan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Livewire\AjukanPersetujuan;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\Perbaikan;
use App\Support\Rupiah;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

/**
 * Menampilkan PersetujuanDiperlukanException sebagai notifikasi Filament yang menetap, dengan tombol
 * "Ajukan persetujuan". Tombol itu mengirim event ke komponen AjukanPersetujuan (dipasang sekali di
 * setiap halaman panel) yang memanggil PersetujuanService::ajukan dengan jenis, jumlah, dan subjek yang sama.
 */
final class TawarkanPersetujuan
{
    public static function kirim(PersetujuanDiperlukanException $e, ?string $uraian = null, ?string $judul = null, ?string $awalan = null): void
    {
        Notification::make()->danger()->persistent()->title($judul ?? __('form_pengurus.judul_perlu_persetujuan'))
            ->body(trim(($awalan ?? __('form_pengurus.belum_dicatat')).' '.$e->getMessage().' '.__('form_pengurus.ajukan_petunjuk')))
            ->actions([
                Action::make('ajukan')->label('Ajukan persetujuan')->button()->close()
                    ->dispatch(AjukanPersetujuan::EVENT, [
                        'jenis' => $e->jenis->value,
                        'jumlah' => $e->jumlah,
                        'uraian' => filled($uraian) ? $uraian : self::uraian($e),
                        'subjekType' => $e->subjek?->getMorphClass(),
                        'subjekId' => $e->subjek?->getKey(),
                        'tindakan' => $e->tindakan,
                    ]),
            ])
            ->send();
    }

    /** Uraian bawaan dari jenis dan subjek; Pimpinan melihatnya di antrean. */
    public static function uraian(PersetujuanDiperlukanException $e): string
    {
        return self::uraianUntuk($e->jenis, $e->jumlah, $e->subjek, $e->tindakan);
    }

    public static function uraianUntuk(JenisPersetujuan $jenis, int $jumlah, ?Model $subjek, ?string $tindakan = null): string
    {
        $label = match ($tindakan) {
            'hapus' => 'Hapus catatan kas',
            'ubah' => 'Ubah catatan kas',
            default => $jenis->label(),
        };

        return match (true) {
            $subjek instanceof Kasus => "{$label} {$subjek->nama_almarhum} ({$subjek->nomor})",
            $subjek instanceof Bahan => "Pembelian {$subjek->nama}",
            $subjek instanceof Perbaikan => "Perbaikan {$subjek->aset?->nama}: {$subjek->uraian}",
            $subjek instanceof KasTransaksi => "{$label}: {$subjek->uraian} ({$subjek->tanggal?->format('d M Y')}, ".Rupiah::format(max((int) $subjek->masuk, (int) $subjek->keluar)).')',
            default => "{$label} ".Rupiah::format($jumlah),
        };
    }
}
