<?php

namespace App\Filament\Anggota\Pages;

use App\Models\AkunAnggota;
use App\Support\NomorWa;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\SimplePage;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Lupa sandi: hanya menandai `minta_reset_pada` bila nomor cocok dengan akun. Pesan selalu sama
 * agar halaman ini tidak bisa dipakai untuk menebak nomor mana yang terdaftar.
 */
class LupaSandi extends SimplePage implements HasForms
{
    use InteractsWithFormActions;
    use InteractsWithForms;
    use WithRateLimiting;

    protected static string $view = 'filament.anggota.lupa-sandi';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('no_wa')->label('Nomor WhatsApp')->tel()->inputMode('tel')->autocomplete('tel')->required()->maxLength(20)->placeholder('08xx...'),
        ])->statePath('data');
    }

    public function kirim(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException) {
            Notification::make()->danger()->title('Terlalu banyak percobaan')->body('Coba lagi beberapa menit lagi.')->send();

            return;
        }

        $no = NomorWa::normalisasi($this->form->getState()['no_wa']);
        if ($no !== null) {
            AkunAnggota::where('no_wa', $no)->first()?->update(['minta_reset_pada' => now()]); // lewat model agar tercatat audit
        }

        $this->form->fill();
        Notification::make()->success()->title('Permintaan diterima')
            ->body('Bila nomor tersebut terdaftar, pengurus akan menghubungi Anda lewat WhatsApp dengan sandi sementara.')
            ->persistent()->send();
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [Action::make('kirim')->label('Minta reset sandi')->submit('kirim')];
    }

    protected function hasFullWidthFormActions(): bool
    {
        return true;
    }

    public function getHeading(): string|Htmlable
    {
        return 'Lupa sandi';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Lupa sandi';
    }
}
