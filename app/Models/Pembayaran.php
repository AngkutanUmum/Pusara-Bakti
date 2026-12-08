<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Pembayaran extends Model implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    protected $table = 'pembayaran';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'dari_impor' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $p) {
            $p->jumlah = (int) $p->iuran + (int) $p->infaq_yayasan + (int) $p->infaq_pb;
        });

        // Kas otomatis selalu mengikuti pembayaran (lewat instance model agar tercatat audit).
        static::updated(function (self $p) {
            $p->unsetRelation('tagihan');
            $p->kas()->get()->each->update([
                'masuk' => $p->jumlah,
                'tanggal' => $p->tanggal,
                'anggota_id' => $p->tagihan->anggota_id,
                'uraian' => $p->uraianKas(),
            ]);
        });
        // Hapus lewat PembayaranService::hapus (kas ikut terhapus dengan persetujuan koreksi_kas).
        static::restored(fn (self $p) => $p->kas()->onlyTrashed()->get()->each->restore());
    }

    public function kas(): HasMany
    {
        return $this->hasMany(KasTransaksi::class);
    }

    public function uraianKas(): string
    {
        $uraian = "Iuran {$this->tagihan->tahun} — {$this->tagihan->anggota->nama}";

        return $this->tahap ? "{$uraian} (tahap {$this->tahap})" : $uraian;
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class);
    }
}
