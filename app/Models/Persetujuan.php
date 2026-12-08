<?php

namespace App\Models;

use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Persetujuan extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'persetujuan';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'jenis' => JenisPersetujuan::class,
            'status' => StatusPersetujuan::class,
            'jumlah' => 'integer',
            'diajukan_pada' => 'datetime',
            'diputuskan_pada' => 'datetime',
            'terpakai_pada' => 'datetime',
        ];
    }

    public function subjek(): MorphTo
    {
        return $this->morphTo();
    }

    public function kasus(): BelongsTo
    {
        return $this->belongsTo(Kasus::class);
    }

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }
}
