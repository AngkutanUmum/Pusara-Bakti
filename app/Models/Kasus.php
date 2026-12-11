<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\LokasiPemandian;
use App\Enums\LokasiWafat;
use App\Enums\MakamJenis;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Kasus extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'kasus';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'jenis_kelamin' => JenisKelamin::class,
            'tanggal_meninggal' => 'date',
            'tanggal_lapor' => 'date',
            'lokasi_wafat' => LokasiWafat::class,
            'butuh_ambulans' => 'boolean',
            'butuh_tandu' => 'boolean',
            'pb_memandikan' => 'boolean',
            'pb_mengkafani' => 'boolean',
            'lokasi_pemandian' => LokasiPemandian::class,
            'makam_jenis' => MakamJenis::class,
            'jadwal_pemakaman' => 'datetime',
            'status' => StatusKasus::class,
            'status_ekonomi' => StatusEkonomi::class,
        ];
    }

    public function almarhum(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'almarhum_id');
    }

    public function bukanAnggota(): bool
    {
        return $this->almarhum_id === null;
    }

    /** Waktu kasus masuk status itu; satu-satunya sumber waktu status adalah kasus_status_log. */
    public function waktuStatus(StatusKasus $status): ?Carbon
    {
        $log = $this->relationLoaded('statusLog')
            ? $this->statusLog->where('status', $status)->sortByDesc('waktu')->first()
            : $this->statusLog()->where('status', $status->value)->latest('waktu')->first();

        return $log?->waktu;
    }

    public function labelWilayah(): string
    {
        return Anggota::formatWilayah($this->kawasan, $this->rw, $this->rt);
    }

    public function statusLog(): HasMany
    {
        return $this->hasMany(KasusStatusLog::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(KasusItem::class);
    }

    public function kasTransaksi(): HasMany
    {
        return $this->hasMany(KasTransaksi::class);
    }

    /**
     * Nominal yang DITETAPKAN di kasus dibanding yang TERJADI di kas (kas ber-kasus_id, terhapus tidak dihitung).
     *
     * @return array<string, array{ditetapkan:int, terjadi:int, selisih:int}>
     */
    public function nominalVsKas(): array
    {
        $baris = $this->bukanAnggota()
            ? ['Biaya pemakaman bukan anggota' => [(int) $this->biaya_non_anggota_nominal, $this->biayaNonAnggotaTerbayar()]]
            : [
                'Uang duka' => [(int) $this->uang_duka_nominal, (int) $this->kasBerkategori('Uang Duka')->sum('keluar')],
                'Santunan' => [(int) $this->santunan_nominal, (int) $this->kasBerkategori('Santunan Tidak Mampu')->sum('keluar')],
            ];

        return array_map(fn (array $b) => ['ditetapkan' => $b[0], 'terjadi' => $b[1], 'selisih' => $b[0] - $b[1]], $baris);
    }

    public function uangDukaDibayar(): bool
    {
        return ! static::whereKey($this->id)->uangDukaBelumDibayar()->exists();
    }

    /** Satu-satunya aturan "uang duka belum dibayar": belum ada kas berkategori Uang Duka untuk kasus ini. */
    public function scopeUangDukaBelumDibayar(Builder $q): Builder
    {
        return $q->whereDoesntHave('kasTransaksi', fn ($t) => $t->whereHas('kategori', fn ($k) => $k->where('nama', 'Uang Duka')));
    }

    public function santunanDibayar(): bool
    {
        return $this->kasBerkategori('Santunan Tidak Mampu')->exists();
    }

    public function biayaNonAnggotaTerbayar(): int
    {
        return (int) $this->kasBerkategori('Biaya Pemakaman Non-Anggota')->sum('masuk');
    }

    /**
     * Ringkasan kas milik kasus ini (kas terhapus-lunak tidak dihitung).
     * per_kategori: nama kategori => total jumlah (masuk bila kas masuk, keluar bila kas keluar).
     *
     * @return array{masuk:int, keluar:int, selisih:int, per_kategori: array<string,int>}
     */
    public function ringkasanBiaya(): array
    {
        $masuk = 0;
        $keluar = 0;
        $per = [];
        foreach ($this->kasTransaksi()->with('kategori')->get() as $kas) {
            $masuk += (int) $kas->masuk;
            $keluar += (int) $kas->keluar;
            $nama = $kas->kategori->nama;
            $per[$nama] = ($per[$nama] ?? 0) + (int) $kas->masuk + (int) $kas->keluar;
        }

        return ['masuk' => $masuk, 'keluar' => $keluar, 'selisih' => $masuk - $keluar, 'per_kategori' => $per];
    }

    private function kasBerkategori(string $nama)
    {
        return $this->kasTransaksi()->whereHas('kategori', fn ($q) => $q->where('nama', $nama));
    }

    /** Kasus berjalan tanpa pembaruan status (atau sejak dibuat) lebih dari $hari hari; dipakai dasbor dan filter daftar. */
    public function scopeBelumDiperbarui(Builder $q, int $hari = 3): Builder
    {
        return $q->where('status', '!=', StatusKasus::Ditutup->value)
            ->whereRaw('COALESCE((SELECT MAX(waktu) FROM kasus_status_log WHERE kasus_status_log.kasus_id = kasus.id), kasus.created_at) < ?', [now()->subDays($hari)]);
    }
}
