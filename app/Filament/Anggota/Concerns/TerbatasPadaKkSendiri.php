<?php

namespace App\Filament\Anggota\Concerns;

use App\Models\Anggota;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Untuk resource panel anggota: semua query dibatasi ke KK akun yang masuk (baris milik siapa pun di KK itu),
 * sehingga ID milik KK lain tidak ditemukan (404). Resource hanya baca: hanya viewAny dan view yang diizinkan.
 */
trait TerbatasPadaKkSendiri
{
    public static function getEloquentQuery(): Builder
    {
        // 0 tidak pernah menjadi ID; jangan pakai null karena where(kolom, null) menjadi whereNull.
        $kkId = Auth::guard('anggota')->user()?->anggota?->kartu_keluarga_id ?? 0;
        $model = static::getModel()::make();

        if ($model instanceof Anggota) {
            return parent::getEloquentQuery()->where($model->qualifyColumn('kartu_keluarga_id'), $kkId);
        }

        return parent::getEloquentQuery()->whereIn($model->qualifyColumn('anggota_id'), Anggota::select('id')->where('kartu_keluarga_id', $kkId));
    }

    public static function can(string $action, ?Model $record = null): bool
    {
        return in_array($action, ['viewAny', 'view'], true);
    }
}
