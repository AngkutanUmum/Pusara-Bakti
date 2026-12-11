<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Satuan iuran Pusara Bakti (bukan KK Dukcapil). */
class KartuKeluarga extends Model
{
    use HasFactory;

    protected $table = 'kartu_keluarga';

    protected $guarded = [];

    public function kepala(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'kepala_id');
    }

    public function anggota(): HasMany
    {
        return $this->hasMany(Anggota::class);
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class);
    }

    /** KK baru dengan orang ini sebagai kepala, dalam satu transaksi agar kepala_id tidak pernah kosong. */
    public static function buatDengan(array $kepala): Anggota
    {
        return DB::transaction(function () use ($kepala) {
            $kk = self::create();
            $a = $kk->anggota()->create(['hubungan' => 'kepala'] + $kepala);
            $kk->update(['kepala_id' => $a->id]);

            return $a->setRelation('kartuKeluarga', $kk);
        });
    }
}
