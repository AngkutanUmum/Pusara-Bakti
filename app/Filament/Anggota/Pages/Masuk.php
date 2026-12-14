<?php

namespace App\Filament\Anggota\Pages;

use App\Exceptions\AkunAnggotaException;
use App\Filament\Concerns\IngatIdentitas;
use App\Services\AkunAnggotaService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Components\ViewField;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\Login;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Masuk memakai AkunAnggotaService::masuk (status, penguncian) alih-alih pemeriksaan bawaan Filament. */
class Masuk extends Login
{
    use IngatIdentitas;

    public function mount(): void
    {
        parent::mount();
        $this->isiIdentitasTeringat('no_wa', 'pb_ingat_wa');
    }

    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(10);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        try {
            $akun = app(AkunAnggotaService::class)->masuk($data['no_wa'], $data['password']);
        } catch (AkunAnggotaException $e) {
            throw ValidationException::withMessages(['data.no_wa' => $e->getMessage()]);
        }

        Auth::guard('anggota')->login($akun);
        session()->regenerate();
        $this->simpanIdentitas('pb_ingat_wa', $data['no_wa'], (bool) ($data['remember'] ?? false));

        return app(LoginResponse::class);
    }

    protected function getForms(): array
    {
        return [
            'form' => $this->form(
                $this->makeForm()
                    ->schema([
                        TextInput::make('no_wa')->label('Nomor WhatsApp')->tel()->required()->autofocus()
                            ->inputMode('tel')->autocomplete('tel')->placeholder('08xx...'),
                        $this->getPasswordFormComponent(),
                        Checkbox::make('remember')->label('Ingat nomor saya'),
                        View::make('filament.anggota.lupa-tautan'),
                        View::make('filament.anggota.bantuan')->viewData(['pesan' => 'Assalamualaikum, saya kesulitan masuk ke akun Pusara Bakti.'])
                            ->visible(fn () => filled(config('dasbor.wa_pengurus'))), // tanpa nomor WA, "Butuh bantuan?" tidak berguna
                    ])
                    ->statePath('data'),
            ),
        ];
    }

    protected function getPasswordFormComponent(): Component
    {
        return ViewField::make('password')->label('Sandi')->view('filament.anggota.field-sandi')
            ->viewData(['autocomplete' => 'current-password'])->required();
    }

    /** Batas per sesi Filament: sisa waktu dalam menit (dibulatkan ke atas), bukan detik. */
    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        return Notification::make()->danger()->title('Terlalu banyak salah.')
            ->body('Coba lagi dalam '.max(1, (int) ceil($exception->secondsUntilAvailable / 60)).' menit.');
    }

    public function getHeading(): string|Htmlable
    {
        return 'Masuk anggota';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Masuk anggota';
    }
}
