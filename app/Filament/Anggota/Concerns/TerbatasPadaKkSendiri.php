<?php

namespace App\Filament\Anggota\Concerns;

use App\Models\Anggota;
use App\Models\Kasus;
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

        // Kasus menunjuk orangnya lewat almarhum_id; yang lain lewat anggota_id.
        $kolom = $model instanceof Kasus ? 'almarhum_id' : 'anggota_id';

        return parent::getEloquentQuery()->whereIn($model->qualifyColumn($kolom), Anggota::select('id')->where('kartu_keluarga_id', $kkId));
    }

    public static function can(string $action, ?Model $record = null): bool
    {
        return in_array($action, ['viewAny', 'view'], true);
    }
}
