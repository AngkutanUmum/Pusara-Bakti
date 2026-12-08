<?php

namespace App\Filament\Anggota\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Untuk resource panel anggota: semua query dibatasi ke `anggota_id` akun yang masuk, sehingga
 * ID milik KK lain tidak ditemukan (404). Resource hanya baca: hanya viewAny dan view yang diizinkan.
 */
trait TerbatasPadaKkSendiri
{
    public static function getEloquentQuery(): Builder
    {
        // 0 tidak pernah menjadi ID; jangan pakai null karena where(kolom, null) menjadi whereNull.
        $anggotaId = Auth::guard('anggota')->user()?->anggota_id ?? 0;

        return parent::getEloquentQuery()->where(static::getModel()::make()->qualifyColumn('anggota_id'), $anggotaId);
    }

    public static function can(string $action, ?Model $record = null): bool
    {
        return in_array($action, ['viewAny', 'view'], true);
    }
}
