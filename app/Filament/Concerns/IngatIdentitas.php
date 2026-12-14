<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Facades\Cookie;

/** "Ingat saya" hanya mengingat email/nomor WA di perangkat ini, bukan menjaga login (pengguna tetap mengetik sandi). */
trait IngatIdentitas
{
    protected function isiIdentitasTeringat(string $kolom, string $cookie): void
    {
        if (filled($nilai = request()->cookie($cookie))) {
            $this->form->fill([$kolom => $nilai, 'remember' => true]);
        }
    }

    /** Dicentang: simpan setahun; tidak dicentang: lupakan identitas yang pernah diingat. */
    protected function simpanIdentitas(string $cookie, ?string $nilai, bool $ingat): void
    {
        Cookie::queue($ingat && filled($nilai) ? Cookie::make($cookie, $nilai, 60 * 24 * 365) : Cookie::forget($cookie));
    }
}
