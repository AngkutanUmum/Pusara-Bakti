<?php

namespace App\Models;

use App\Enums\JenisMutasi;
use App\Enums\StatusKasus;
use App\Enums\SumberItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bahan extends Model
{
    protected $table = 'bahan';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }

    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiStok::class);
    }

    /** Σ masuk − Σ keluar (baris terhapus tidak dihitung oleh SoftDeletes). */
    public function stok(): int
    {
        $m = $this->mutasi();

        return (int) (clone $m)->where('jenis', JenisMutasi::Masuk->value)->sum('jumlah')
            - (int) (clone $m)->where('jenis', JenisMutasi::Keluar->value)->sum('jumlah');
    }

    /** null bila stok_minimum kosong; selain itu habis / menipis / aman. */
    public function status(): ?string
    {
        if ($this->stok_minimum === null) {
            return null;
        }

        $stok = $this->stok();

        return match (true) {
            $stok <= 0 => 'habis',
            $stok <= (int) $this->stok_minimum => 'menipis',
            default => 'aman',
        };
    }

    /** Bahan yang status()-nya menipis atau habis: stok_minimum terisi dan stok (mutasi tidak terhapus) <= stok_minimum. */
    public function scopeMenipis(Builder $q): Builder
    {
        return $q->whereNotNull('stok_minimum')
            ->whereRaw("coalesce((select sum(case when m.jenis = 'masuk' then m.jumlah else -m.jumlah end) from mutasi_stok m where m.bahan_id = bahan.id and m.deleted_at is null), 0) <= bahan.stok_minimum");
    }

    /**
     * stok() dikurangi yang sedang dibawa kasus yang sudah berangkat tetapi belum dinilai (stok baru berkurang saat
     * penutupan sebanyak jumlah_terpakai). Kasus dan item terhapus tidak dihitung.
     */
    public function stokTersedia(): int
    {
        $dibawa = (int) KasusItem::where('bahan_id', $this->id)
            ->where('sumber', SumberItem::Gudang->value)
            ->whereNull('jumlah_terpakai')
            ->whereHas('kasus', fn ($q) => $q->whereIn('status', [StatusKasus::Pengiriman->value, StatusKasus::Dimakamkan->value]))
            ->sum('jumlah');

        return $this->stok() - $dibawa;
    }
}
