<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Aset extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'aset';

    protected $guarded = [];

    /** Tag audit sementara (bukan atribut, tidak disimpan di tabel aset). */
    public array $auditTags = [];

    protected function casts(): array
    {
        return ['tanggal_beli' => 'date', 'lacak_kondisi' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Aset tanpa pelacakan kondisi (mis. Ambulans) tidak punya jumlah rusak.
        static::saving(function (self $aset) {
            if ($aset->lacak_kondisi === false) {
                $aset->jumlah_rusak = 0;
            }
        });
    }

    public function generateTags(): array
    {
        return $this->auditTags;
    }

    public function perbaikan(): HasMany
    {
        return $this->hasMany(Perbaikan::class);
    }

    public function pemakaian(): HasMany
    {
        return $this->hasMany(PemakaianAset::class);
    }

    /** Jumlah − rusak − yang sedang dipinjam pada tanggal itu (default hari ini). */
    public function tersedia(?CarbonInterface $pada = null): int
    {
        $pada = ($pada ?? now())->toDateString();
        $dipinjam = (int) $this->pemakaian()
            ->whereDate('tanggal_mulai', '<=', $pada)
            ->where(fn ($q) => $q->whereNull('tanggal_kembali')->orWhereDate('tanggal_kembali', '>', $pada))
            ->sum('jumlah');

        return $this->jumlah - $this->jumlah_rusak - $dipinjam;
    }

    /** Nilai terkecil tersedia() pada $dari dan pada tiap tanggal mulai pemakaian setelahnya. */
    public function tersediaMinimum(CarbonInterface $dari): int
    {
        $titik = $this->pemakaian()->whereDate('tanggal_mulai', '>', $dari->toDateString())
            ->pluck('tanggal_mulai')->map(fn ($t) => Carbon::parse($t));

        return $titik->map(fn ($t) => $this->tersedia($t))->push($this->tersedia($dari))->min();
    }
}
