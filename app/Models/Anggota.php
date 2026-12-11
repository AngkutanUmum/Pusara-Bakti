<?php

namespace App\Models;

use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Support\NomorWa;
use Illuminate\Database\Eloquent\Builder;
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
            'status_keanggotaan' => StatusAnggota::class,
            'status_ekonomi' => StatusEkonomi::class,
            'tanggal_meninggal' => 'date',
        ];
    }

    protected function setNoWaAttribute(?string $nilai): void
    {
        $this->attributes['no_wa'] = NomorWa::normalisasi($nilai);
    }

    protected static function booted(): void
    {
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

    public function kartuKeluarga(): BelongsTo
    {
        return $this->belongsTo(KartuKeluarga::class);
    }

    /** Semua orang di KK yang sama, termasuk diri sendiri. */
    public function satuKk(): HasMany
    {
        return $this->hasMany(self::class, 'kartu_keluarga_id', 'kartu_keluarga_id');
    }

    /** KK yang dikepalai orang ini (paling banyak satu). */
    public function kepalaDari(): HasOne
    {
        return $this->hasOne(KartuKeluarga::class, 'kepala_id');
    }

    /** Anggota yang tercatat langsung di lokasi impor ini (kawasan + RW + RT; null dicocokkan sebagai kosong). */
    public function scopeDiLokasi(Builder $q, array $lokasi): void
    {
        foreach (['kawasan', 'rw', 'rt'] as $k) {
            ($lokasi[$k] ?? null) === null ? $q->whereNull($k) : $q->where($k, $lokasi[$k]);
        }
    }

    /** Yang ditagih iuran tahap ini: kepala KK yang aktif dan masih hidup. */
    public function scopeDitagih(Builder $q): void
    {
        $q->has('kepalaDari')->aktifHidup();
    }

    public function isKepala(): bool
    {
        return $this->kartuKeluarga?->kepala_id === $this->id;
    }

    /** Anggota aktif dan masih hidup: boleh masuk portal dan memegang akun. */
    public function aktif(): bool
    {
        return $this->status_keanggotaan === StatusAnggota::Aktif && ! $this->meninggal();
    }

    public function scopeAktifHidup(Builder $q): void
    {
        $q->where('status_keanggotaan', StatusAnggota::Aktif->value)->whereNull('tanggal_meninggal');
    }

    public function meninggal(): bool
    {
        return $this->tanggal_meninggal !== null;
    }

    /** Kolom alamat yang kosong diambil dari kepala KK. @return array{alamat: ?string, kawasan: ?string, rw: ?int, rt: ?int} */
    public function lokasi(): array
    {
        $kepala = $this->isKepala() ? $this : $this->kartuKeluarga?->kepala;
        $ambil = fn (string $k) => $this->{$k} ?? $kepala?->{$k};

        return ['alamat' => $ambil('alamat'), 'kawasan' => $ambil('kawasan'), 'rw' => $ambil('rw'), 'rt' => $ambil('rt')];
    }

    /** Kawasan yang sudah pernah dipakai, urut nama. @return array<string, string> */
    public static function daftarKawasan(): array
    {
        return self::query()->whereNotNull('kawasan')->distinct()->orderBy('kawasan')->pluck('kawasan', 'kawasan')->all();
    }

    /** Nilai terdaftar yang sama bila hanya beda huruf besar/kecil atau spasi; selain itu input yang dirapikan. */
    public static function rapikanKawasan(?string $input): ?string
    {
        $rapi = trim(preg_replace('/\s+/u', ' ', (string) $input));
        if ($rapi === '') {
            return null;
        }

        return collect(self::daftarKawasan())->first(fn (string $k) => mb_strtolower($k) === mb_strtolower($rapi)) ?? $rapi;
    }

    /** Kawasan terdaftar yang mirip (sama, atau saling mengandung tanpa beda huruf) untuk saran "mungkin maksud Anda". */
    public static function kawasanMirip(string $input): ?string
    {
        $cari = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $input)));
        if ($cari === '') {
            return null;
        }
        $daftar = collect(self::daftarKawasan());

        return $daftar->first(fn (string $k) => mb_strtolower($k) === $cari)
            ?? $daftar->first(fn (string $k) => str_contains($cari, mb_strtolower($k)) || str_contains(mb_strtolower($k), $cari));
    }

    /** Mis. "Duta Indah RW 15 RT 3" atau "Sigma"; "-" bila kosong. */
    public static function formatWilayah(?string $kawasan, ?int $rw, ?int $rt): string
    {
        $teks = implode(' ', array_filter([$kawasan, $rw !== null ? "RW {$rw}" : null, $rt !== null ? "RT {$rt}" : null]));

        return $teks !== '' ? $teks : '-';
    }

    public function labelWilayah(): string
    {
        ['kawasan' => $kawasan, 'rw' => $rw, 'rt' => $rt] = $this->lokasi();

        return self::formatWilayah($kawasan, $rw, $rt);
    }

    public function alamatLengkap(): string
    {
        $wilayah = $this->labelWilayah();

        return implode(', ', array_filter([$this->lokasi()['alamat'], $wilayah !== '-' ? $wilayah : null], fn ($v) => filled($v)));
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
