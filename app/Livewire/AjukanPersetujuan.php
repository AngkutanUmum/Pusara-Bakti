<?php

namespace App\Livewire;

use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Exceptions\PersetujuanException;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\Perbaikan;
use App\Models\Persetujuan;
use App\Services\PersetujuanService;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Pendengar tombol "Ajukan persetujuan" (lihat App\Filament\Concerns\TawarkanPersetujuan). Dipasang sekali
 * per halaman panel admin lewat render hook. Data datang dari peramban, jadi peran dan subjek diperiksa ulang;
 * pengajuan sendiri tidak memindahkan uang (Pimpinan tetap memutuskan).
 */
class AjukanPersetujuan extends Component
{
    public const EVENT = 'ajukan-persetujuan';

    /** Subjek yang sah untuk persetujuan. */
    private const SUBJEK = [Kasus::class, Bahan::class, Perbaikan::class, KasTransaksi::class];

    #[On(self::EVENT)]
    public function ajukan(string $jenis, int $jumlah, string $uraian, ?string $subjekType = null, int|string|null $subjekId = null, ?string $tindakan = null): void
    {
        $user = auth()->user();
        abort_unless($user?->bisaUbah(), 403);
        $jenis = JenisPersetujuan::tryFrom($jenis) ?? abort(422);
        // Koreksi kas wajib menyebut tindakannya; jenis lain tidak punya tindakan.
        if ($jenis === JenisPersetujuan::KoreksiKas) {
            abort_unless(in_array($tindakan, ['ubah', 'hapus'], true), 422);
        } else {
            $tindakan = null;
        }

        $subjek = null;
        if ($subjekType !== null) {
            abort_unless(in_array($subjekType, self::SUBJEK, true), 403);
            $subjek = $subjekType::find($subjekId) ?? abort(404);
            // Pimpinan harus membaca apa rekamannya sebenarnya, bukan teks kiriman peramban.
            $uraian = TawarkanPersetujuan::uraianUntuk($jenis, $jumlah, $subjek, $tindakan);
        }

        // Klik ganda / pengajuan ulang: jangan menggandakan pengajuan yang masih menunggu.
        $sudahAda = Persetujuan::where('jenis', $jenis->value)->where('status', StatusPersetujuan::Menunggu->value)
            ->where('jumlah', $jumlah)->where('diajukan_oleh', $user->id)->where('tindakan', $tindakan)
            ->where('subjek_type', $subjek?->getMorphClass())->where('subjek_id', $subjek?->getKey())
            ->exists();
        if ($sudahAda) {
            Notification::make()->info()->title('Pengajuan ini sudah dikirim dan masih menunggu keputusan Pimpinan.')->send();

            return;
        }

        try {
            app(PersetujuanService::class)->ajukan($jenis, $jumlah, $uraian, $user, $subjek, tindakan: $tindakan);
            Notification::make()->success()->title('Persetujuan diajukan')
                ->body('Menunggu keputusan Pimpinan. Setelah disetujui, ulangi transaksinya.')->send();
        } catch (PersetujuanException $e) {
            Notification::make()->danger()->title('Pengajuan gagal')->body($e->getMessage())->send();
        }
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
