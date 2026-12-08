<?php

namespace App\Filament\Resources\PembayaranResource\Pages;

use App\Enums\AkunKas;
use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\PembayaranResource;
use App\Filament\Support\FormPengurus;
use App\Models\Tagihan;
use App\Services\PembayaranService;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CreatePembayaran extends CreateRecord
{
    use KembaliKeDaftar;

    protected static string $resource = PembayaranResource::class;

    /** "Buat & buat lagi" melewati modal konfirmasi, jadi dimatikan untuk catatan uang. */
    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return FormPengurus::aksiBuat($this, function (array $d): string {
            $total = FormPengurus::angka($d['iuran'] ?? 0) + FormPengurus::angka($d['infaq_yayasan'] ?? 0) + FormPengurus::angka($d['infaq_pb'] ?? 0);
            $tgl = filled($d['tanggal'] ?? null) ? Carbon::parse($d['tanggal'])->translatedFormat('j M Y') : '-';
            $tagihan = filled($d['tagihan_id'] ?? null) ? Tagihan::with('anggota')->find($d['tagihan_id']) : null;

            return 'Catat pembayaran iuran '.Rupiah::format($total).($tagihan ? " dari {$tagihan->anggota->nama}" : '')." pada {$tgl}?";
        });
    }

    protected function getCreatedNotification(): ?Notification
    {
        $p = $this->record;

        return FormPengurus::notifikasi('Pembayaran iuran', (int) $p->iuran + (int) $p->infaq_yayasan + (int) $p->infaq_pb,
            $p->tanggal, PembayaranResource::getUrl('edit', ['record' => $p]));
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(PembayaranService::class)->catat(
            Tagihan::findOrFail($data['tagihan_id']),
            Carbon::parse($data['tanggal']),
            [
                'iuran' => (int) $data['iuran'],
                'infaq_yayasan' => (int) $data['infaq_yayasan'],
                'infaq_pb' => (int) $data['infaq_pb'],
            ],
            AkunKas::from($data['akun']),
            isset($data['tahap']) ? (int) $data['tahap'] : null,
            $data['keterangan'] ?? null,
            bukti: $data['bukti'] ?? null,
        );
    }
}
