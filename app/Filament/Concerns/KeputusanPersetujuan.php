<?php

namespace App\Filament\Concerns;

use App\Enums\Peran;
use App\Exceptions\PersetujuanException;
use App\Models\Persetujuan;
use App\Models\User;
use App\Services\PersetujuanService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

/** Tombol Setujui/Tolak Pimpinan untuk widget (Persetujuan, Perlu tindakan); keputusan tetap lewat PersetujuanService. */
trait KeputusanPersetujuan
{
    private function pimpinan(): bool
    {
        return auth()->user()?->peran === Peran::Pimpinan;
    }

    public function setujuiAction(): Action
    {
        return Action::make('setujui')->label('Setujui')->color('success')->size('sm')
            ->form([Textarea::make('catatan')->label('Catatan (opsional)')->maxLength(1000)])
            ->action(function (array $data, array $arguments) {
                if ($this->putuskan($arguments, fn (PersetujuanService $s, Persetujuan $p, User $u) => $s->setujui($p, $u, $data['catatan'] ?? null), 'Pengajuan tidak dapat disetujui')) {
                    Notification::make()->success()->title(__('form_pengurus.disetujui'))->send();
                }
            });
    }

    public function tolakAction(): Action
    {
        return Action::make('tolak')->label('Tolak')->color('danger')->size('sm')
            ->form([Textarea::make('catatan')->label('Alasan penolakan')->required()->maxLength(1000)])
            ->action(function (array $data, array $arguments) {
                if ($this->putuskan($arguments, fn (PersetujuanService $s, Persetujuan $p, User $u) => $s->tolak($p, $u, $data['catatan']), 'Pengajuan tidak dapat ditolak')) {
                    Notification::make()->success()->title('Ditolak. Alasan Bapak/Ibu sudah dicatat.')->send();
                }
            });
    }

    private function putuskan(array $arguments, callable $aksi, string $judulGalat): bool
    {
        abort_unless($this->pimpinan(), 403);
        try {
            $aksi(app(PersetujuanService::class), Persetujuan::findOrFail($arguments['id']), auth()->user());

            return true;
        } catch (PersetujuanException $e) {
            Notification::make()->danger()->title($judulGalat)->body($e->getMessage())->persistent()->send();

            return false;
        }
    }
}
