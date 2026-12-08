<?php

namespace App\Filament\Resources\KasTransaksiResource\Pages;

use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Support\FormPengurus;
use App\Models\KasTransaksi;
use App\Services\KasService;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;

class EditKasTransaksi extends EditRecord
{
    use KembaliKeDaftar;

    protected static string $resource = KasTransaksiResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->using(fn (KasTransaksi $record) => KasTransaksiResource::hapusLewatService($record))];
    }

    protected function getSaveFormAction(): Action
    {
        return FormPengurus::aksiSimpan($this, function (array $d): string {
            $keluar = FormPengurus::angka($d['keluar'] ?? 0);
            $jenis = $keluar > 0 ? 'uang keluar' : 'uang masuk';
            $nominal = Rupiah::format($keluar > 0 ? $keluar : FormPengurus::angka($d['masuk'] ?? 0));
            $tgl = filled($d['tanggal'] ?? null) ? Carbon::parse($d['tanggal'])->translatedFormat('j M Y') : '-';

            return "Simpan koreksi: {$jenis} {$nominal} untuk ".($d['uraian'] ?? '-')." pada {$tgl}?";
        });
    }

    /** Simpan lewat KasService::koreksi (persetujuan koreksi_kas + validasi ulang). */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(KasService::class)->koreksi($record, $data, auth()->user());
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e, judul: 'Perubahan kas belum disimpan');
        } catch (LogicException|InvalidArgumentException $e) {
            Notification::make()->danger()->persistent()->title('Perubahan kas gagal disimpan')->body($e->getMessage())->send();
        }

        throw new Halt;
    }

    protected function getRedirectUrl(): string
    {
        return KasTransaksiResource::urlDaftar($this->getRecord());
    }
}
