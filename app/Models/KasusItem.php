<?php

namespace App\Models;

use App\Enums\SumberItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class KasusItem extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'kasus_item';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sumber' => SumberItem::class];
    }

    /** Aset atau bahan; tepat satu dari aset_id/bahan_id terisi. */
    public function adalahAset(): bool
    {
        return $this->aset_id !== null;
    }

    public function namaBarang(): string
    {
        return $this->adalahAset() ? (string) $this->aset?->nama : (string) $this->bahan?->nama;
    }

    /** Aset: kembali baik = jumlah − rusak − hilang (dihitung, tidak disimpan); null bila belum dinilai. */
    public function jumlahBaik(): ?int
    {
        return $this->jumlah_rusak === null ? null : $this->jumlah - $this->jumlah_rusak - (int) $this->jumlah_hilang;
    }

    /** Sudah dinilai saat penutupan (aset: rusak/hilang, bahan: terpakai). */
    public function sudahDinilai(): bool
    {
        return $this->adalahAset() ? $this->jumlah_rusak !== null : $this->jumlah_terpakai !== null;
    }

    public function kasus(): BelongsTo
    {
        return $this->belongsTo(Kasus::class);
    }

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class)->withTrashed();
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }

    public function pemakaianAset(): BelongsTo
    {
        return $this->belongsTo(PemakaianAset::class)->withTrashed();
    }
}
