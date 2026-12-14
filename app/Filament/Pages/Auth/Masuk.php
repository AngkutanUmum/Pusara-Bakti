<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Concerns\IngatIdentitas;
use Filament\Forms\Components\Component;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login;

/** Masuk panel pengurus: sama dengan bawaan Filament, tanpa tabindex positif (urutan fokus mengikuti urutan layar). */
class Masuk extends Login
{
    use IngatIdentitas;

    protected static bool $isDiscovered = false;

    public function mount(): void
    {
        parent::mount();
        $this->isiIdentitasTeringat('email', 'pb_ingat_email');
    }

    /** Login tidak pernah "diingat" (remember token); kotak "Ingat saya" hanya menyimpan email di perangkat. */
    public function authenticate(): ?LoginResponse
    {
        $ingat = (bool) ($this->data['remember'] ?? false);
        $this->data['remember'] = false;

        try {
            $respons = parent::authenticate();
        } finally {
            $this->data['remember'] = $ingat;
        }

        if ($respons) {
            $this->simpanIdentitas('pb_ingat_email', $this->data['email'] ?? null, $ingat);
        }

        return $respons;
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->extraInputAttributes([]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->extraInputAttributes([]);
    }
}
