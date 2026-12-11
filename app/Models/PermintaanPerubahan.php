<?php

namespace App\Models;

use App\Enums\JenisPerubahan;
use App\Enums\StatusPermintaan;
use App\Support\NomorWa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class PermintaanPerubahan extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'permintaan_perubahan';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'jenis' => JenisPerubahan::class,
            'status' => StatusPermintaan::class,
            'data' => 'array',
            'ditangani_pada' => 'datetime',
        ];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'target_anggota_id');
    }

    public function penangan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh');
    }

    /** Apakah menyetujui permintaan ini mengganti nomor login (akun ada dan nomor berbeda). */
    public function mengubahNomorLogin(): bool
    {
        $baru = NomorWa::normalisasi($this->data['no_wa'] ?? null);

        return $this->jenis === JenisPerubahan::UbahKontak && $baru !== null
            && $baru !== $this->anggota?->no_wa && $this->anggota?->akun()->exists();
    }
}
