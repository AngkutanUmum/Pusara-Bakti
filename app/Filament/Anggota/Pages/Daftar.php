<?php

namespace App\Filament\Anggota\Pages;

use App\Exceptions\AkunAnggotaException;
use App\Services\AkunAnggotaService;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Components\ViewField;
use Filament\Http\Responses\Auth\Contracts\RegistrationResponse;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\Register;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Pendaftaran akun anggota: akun berstatus menunggu sampai disetujui pengurus. */
class Daftar extends Register
{
    protected static string $view = 'filament.anggota.daftar';

    /** Setelah berhasil mendaftar, halaman menampilkan langkah berikutnya sebagai ganti formulir. */
    public bool $selesai = false;

    public function register(): ?RegistrationResponse
    {
        // Validasi form lebih dulu: salah ketik tidak memakai kuota (banyak anggota berbagi satu IP, mis. wifi masjid).
        $data = $this->form->getState();

        if (! $this->catatPercobaan()) {
            Notification::make()->danger()->title('Terlalu banyak percobaan pendaftaran')
                ->body('Coba lagi nanti atau hubungi pengurus.')->send();

            return null;
        }

        try {
            app(AkunAnggotaService::class)->daftar($data['no_wa'], $data['password']);
        } catch (AkunAnggotaException $e) {
            throw ValidationException::withMessages(['data.no_wa' => $e->getMessage()]);
        }

        $this->form->fill();
        $this->selesai = true;

        Notification::make()->success()->title('Menunggu persetujuan')
            ->body('Pendaftaran diterima. Pengurus akan mencocokkan data Anda lewat WhatsApp sebelum akun bisa dipakai.')
            ->persistent()->send();

        return null;
    }

    /** Batas per IP memakai limiter bernama `daftar-anggota`; hanya percobaan yang lolos validasi form yang dihitung. */
    private function catatPercobaan(): bool
    {
        $limit = RateLimiter::limiter('daftar-anggota')(request());
        $kunci = 'daftar-anggota:'.$limit->key;

        if (RateLimiter::tooManyAttempts($kunci, $limit->maxAttempts)) {
            return false;
        }
        RateLimiter::hit($kunci, $limit->decaySeconds);

        return true;
    }

    protected function getForms(): array
    {
        return [
            'form' => $this->form(
                $this->makeForm()
                    ->schema([
                        TextInput::make('no_wa')->label('Nomor WhatsApp')->tel()->required()->maxLength(20)
                            ->inputMode('tel')->autocomplete('tel')
                            ->placeholder('08xx...')->helperText('Nomor yang tercatat pada data keanggotaan.'),
                        ViewField::make('password')->label('Sandi')->view('filament.anggota.field-sandi')
                            ->viewData(['autocomplete' => 'new-password'])
                            ->required()->rules(['min:8'])->same('passwordConfirmation'),
                        ViewField::make('passwordConfirmation')->label('Ulangi sandi')->view('filament.anggota.field-sandi')
                            ->viewData(['autocomplete' => 'new-password'])->required()->dehydrated(false),
                        Placeholder::make('pernyataan')->label('Penggunaan data pribadi')
                            ->content(fn () => config('dasbor.pernyataan_data')),
                        Checkbox::make('setuju')->label('Saya memahami pernyataan penggunaan data di atas')->accepted()
                            ->validationMessages(['accepted' => 'Centang kotak ini dulu untuk melanjutkan.']), // label panjang membuat pesan bawaan janggal
                        View::make('filament.anggota.bantuan')->viewData(['pesan' => 'Assalamualaikum, saya mau mendaftar akun Pusara Bakti tetapi nomor saya belum terdaftar.'])
                            ->visible(fn () => filled(config('dasbor.wa_pengurus'))), // tanpa nomor WA, "Butuh bantuan?" tidak berguna
                    ])
                    ->statePath('data'),
            ),
        ];
    }

    public function getHeading(): string|Htmlable
    {
        return 'Daftar akun anggota';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Daftar akun anggota';
    }
}
