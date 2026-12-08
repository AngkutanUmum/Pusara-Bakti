<?php

namespace App\Models;

use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Support\NomorWa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Anggota extends Model implements AuditableContract
{
    use Auditable, HasFactory;

    protected $table = 'anggota';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => StatusAnggota::class,
            'status_ekonomi' => StatusEkonomi::class,
            'status_ekonomi_tanggal' => 'date',
            'tanggal_meninggal' => 'date',
        ];
    }

    protected function setNoWaAttribute(?string $nilai): void
    {
        $this->attributes['no_wa'] = NomorWa::normalisasi($nilai);
    }

    protected static function booted(): void
    {
        static::saving(function (self $a) {
            if ($a->status_ekonomi !== StatusEkonomi::TidakMampu) {
                $a->status_ekonomi_oleh = null;
                $a->status_ekonomi_tanggal = null;
            }
        });

        // Satu-satunya jalur sinkron nomor login: setiap perubahan anggota.no_wa (form pengurus, permintaan
        // perubahan, dll.) ikut mengubah akun_anggota.no_wa lewat model agar tercatat audit.
        static::saved(function (self $a) {
            if ($a->wasRecentlyCreated ? $a->no_wa === null : ! $a->wasChanged('no_wa')) {
                return;
            }
            if ($a->no_wa !== null) {
                AkunAnggota::lepasNomorBasi($a->no_wa, $a->id);
            }
            $a->akun()->first()?->update(['no_wa' => $a->no_wa]);
        });
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class);
    }

    public function keluarga(): HasMany
    {
        return $this->hasMany(Keluarga::class);
    }

    public function pewarisDari(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pewaris_dari_id');
    }

    public function akun(): HasOne
    {
        return $this->hasOne(AkunAnggota::class);
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class);
    }
}
