<?php

namespace App\Filament\Widgets;

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusPermintaan;
use App\Enums\StatusPersetujuan;
use App\Filament\Concerns\KeputusanPersetujuan;
use App\Filament\Resources\AkunAnggotaResource;
use App\Filament\Resources\KasusResource;
use App\Filament\Resources\PermintaanPerubahanResource;
use App\Filament\Resources\PersetujuanResource;
use App\Models\AkunAnggota;
use App\Models\PermintaanPerubahan;
use App\Models\Persetujuan;
use App\Services\DasborService;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Widgets\Widget;

/** Paling atas di Beranda: yang menunggu tindakan peran ini, dengan tautan langsung. Pimpinan memutuskan di tempat. */
class PerluTindakanWidget extends Widget implements HasActions, HasForms
{
    use InteractsWithActions, InteractsWithForms, KeputusanPersetujuan;

    protected static ?int $sort = 0;

    // Tidak ditunda: bagian terpenting harus ada saat halaman terbuka, tanpa kerangka kosong yang bergeser.
    protected static bool $isLazy = false;

    protected static string $view = 'filament.widgets.perlu-tindakan';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->peran instanceof Peran;
    }

    protected function getViewData(): array
    {
        if ($this->pimpinan()) {
            return ['pimpinan' => true, 'tugas' => [], 'antrean' => Persetujuan::with(['subjek', 'kasus', 'pemohon'])
                ->where('status', StatusPersetujuan::Menunggu->value)->orderBy('diajukan_pada')->get()
                ->map(fn (Persetujuan $p) => ['p' => $p, 'untuk' => PersetujuanResource::subjekLabel($p)])];
        }

        $menunggu = fn (string $kelas) => ['tableFilters' => ['status' => ['value' => 'menunggu']]];
        $tugas = [
            [AkunAnggota::where('status', StatusAkunAnggota::Menunggu->value)->count(), ':n akun anggota menunggu persetujuan', AkunAnggotaResource::getUrl('index', $menunggu('akun'))],
            [PermintaanPerubahan::where('status', StatusPermintaan::Menunggu->value)->count(), ':n permintaan perubahan menunggu', PermintaanPerubahanResource::getUrl('index', $menunggu('permintaan'))],
            [app(DasborService::class)->kasusTanpaPembaruan(3), ':n kasus berjalan belum diperbarui lebih dari 3 hari', KasusResource::getUrl('index', ['tableFilters' => ['belum_diperbarui' => ['isActive' => '1']]])],
            [Persetujuan::where('diajukan_oleh', auth()->id())->where('status', StatusPersetujuan::Ditolak->value)->where('diputuskan_pada', '>=', now()->subDays(7))->count(),
                ':n pengajuan ditolak perlu ditindaklanjuti', PersetujuanResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'ditolak']]])],
        ];

        return ['pimpinan' => false, 'antrean' => collect(), 'tugas' => collect($tugas)->filter(fn ($t) => $t[0] > 0)
            ->map(fn ($t) => ['n' => $t[0], 'teks' => str_replace(':n', (string) $t[0], $t[1]), 'url' => $t[2]])->values()];
    }
}
