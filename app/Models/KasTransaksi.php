<?php

namespace App\Models;

use App\Enums\AkunKas;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class KasTransaksi extends Model implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'kas_transaksi';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'akun' => AkunKas::class];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KasKategori::class, 'kas_kategori_id');
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }
}
