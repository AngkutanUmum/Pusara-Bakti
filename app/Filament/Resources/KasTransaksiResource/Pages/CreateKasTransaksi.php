<?php

namespace App\Filament\Resources\KasTransaksiResource\Pages;

use App\Enums\AkunKas;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\KasusResource;
use App\Filament\Support\FormPengurus;
use App\Models\Kasus;
use App\Services\KasService;
use App\Services\KasusBiayaService;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

class CreateKasTransaksi extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = KasTransaksiResource::class;

    /** "Buat & buat lagi" melewati modal konfirmasi, jadi dimatikan untuk catatan uang. */
    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return FormPengurus::aksiBuat($this, function (array $d): string {
            $keluar = FormPengurus::angka($d['keluar'] ?? 0);
            $jenis = $keluar > 0 ? 'uang keluar' : 'uang masuk';
            $nominal = Rupiah::format($keluar > 0 ? $keluar : FormPengurus::angka($d['masuk'] ?? 0));
            $tgl = filled($d['tanggal'] ?? null) ? Carbon::parse($d['tanggal'])->translatedFormat('j M Y') : '-';

            return "Catat {$jenis} {$nominal} untuk ".($d['uraian'] ?? '-')." pada {$tgl}?";
        });
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            // Uang duka lewat pembayaran kasus, agar kasus ikut tercatat sudah dibayar.
            if (filled($data['kasus_id'] ?? null)) {
                return app(KasusBiayaService::class)->bayarUangDuka(Kasus::findOrFail($data['kasus_id']), Carbon::parse($data['tanggal']),
                    AkunKas::from($data['akun']), bukti: $data['bukti'] ?? null);
            }

            return app(KasService::class)->catat($data);
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e, $data['uraian'] ?? null, 'Transaksi kas belum disimpan');

            throw new Halt;
        } catch (LogicException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        $t = $this->record;
        $keluar = (int) $t->keluar;

        return FormPengurus::notifikasi($keluar > 0 ? 'Uang keluar' : 'Uang masuk', $keluar > 0 ? $keluar : (int) $t->masuk,
            // Baris kas milik kasus tidak bisa dibuka dari menu Kas, jadi tautannya ke halaman kasus.
            $t->tanggal, $t->kasus_id ? KasusResource::getUrl('view', ['record' => $t->kasus_id]) : KasTransaksiResource::getUrl('edit', ['record' => $t]));
    }

    protected function getRedirectUrl(): string
    {
        return KasTransaksiResource::urlDaftar($this->getRecord());
    }
}
