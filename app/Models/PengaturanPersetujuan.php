<?php

namespace App\Models;

use App\Enums\JenisPersetujuan;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class PengaturanPersetujuan extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'pengaturan_persetujuan';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'jenis' => JenisPersetujuan::class,
            'wajib' => 'boolean',
            'batas_nominal' => 'integer',
        ];
    }
}
