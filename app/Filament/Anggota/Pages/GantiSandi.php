<?php

namespace App\Filament\Anggota\Pages;

use App\Exceptions\AkunAnggotaException;
use App\Services\AkunAnggotaService;
use Filament\Actions\Action;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Ganti sandi; wajib dibuka setelah reset atau pembuatan akun oleh pengurus (lihat AkunAnggotaAktif). */
class GantiSandi extends Page implements HasForms
{
    use InteractsWithFormActions;
    use InteractsWithForms;

    protected static string $view = 'filament.anggota.ganti-sandi';

    protected static ?string $slug = 'ganti-sandi';

    protected static ?string $title = 'Ganti sandi';

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 10;

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            ViewField::make('sandi_lama')->label('Sandi saat ini')->view('filament.anggota.field-sandi')
                ->viewData(['autocomplete' => 'current-password'])->required()->rules(['current_password:anggota']),
            ViewField::make('sandi')->label('Sandi baru')->view('filament.anggota.field-sandi')
                ->viewData(['autocomplete' => 'new-password'])->required()->rules(['min:8'])->confirmed()->different('sandi_lama'),
            ViewField::make('sandi_confirmation')->label('Ulangi sandi baru')->view('filament.anggota.field-sandi')
                ->viewData(['autocomplete' => 'new-password'])->required(),
        ])->statePath('data');
    }

    public function simpan(): void
    {
        $data = $this->form->getState();
        $akun = Auth::guard('anggota')->user();

        try {
            app(AkunAnggotaService::class)->gantiSandi($akun, $data['sandi']);
        } catch (AkunAnggotaException $e) {
            throw ValidationException::withMessages(['data.sandi' => $e->getMessage()]);
        }

        // Sesi ini tetap sah setelah hash sandi berubah: AuthenticateSession (authMiddleware panel anggota, guard
        // `anggota`) membandingkan password_hash_anggota di sesi dengan hash di database.
        $akun->refresh();
        session()->put('password_hash_anggota', $akun->getAuthPassword());

        Notification::make()->success()->title('Sandi diganti')->send();
        $this->redirect(Profil::getUrl());
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [Action::make('simpan')->label('Simpan sandi')->submit('simpan')];
    }
}
