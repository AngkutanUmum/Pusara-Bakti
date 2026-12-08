<?php

namespace App\Filament\Concerns;

/** Halaman buat dan ubah: setelah Buat/Simpan pengurus kembali ke daftar, bukan tetap di formulir. */
trait KembaliKeDaftar
{
    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
