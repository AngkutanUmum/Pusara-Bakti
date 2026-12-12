<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Satuan iuran Pusara Bakti (bukan KK Dukcapil). */
class KartuKeluarga extends Model
{
    use HasFactory;

    protected $table = 'kartu_keluarga';

    protected $guarded = [];

    public function kepala(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'kepala_id');
    }

    public function anggota(): HasMany
    {
        return $this->hasMany(Anggota::class);
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class);
    }

    /** KK baru dengan orang ini sebagai kepala, dalam satu transaksi agar kepala_id tidak pernah kosong. */
    public static function buatDengan(array $kepala): Anggota
    {
        return DB::transaction(function () use ($kepala) {
            $kk = self::create();
            $a = $kk->anggota()->create(['hubungan' => 'kepala'] + $kepala);
            $kk->update(['kepala_id' => $a->id]);

            return $a->setRelation('kartuKeluarga', $kk);
        });
    }

    /**
     * Pindahkan anggota terdaftar yang sendirian di KK-nya ke KK ini (mis. kepala hasil impor yang ternyata anak).
     * Semua tagihannya ikut, alamat/wilayahnya mengikuti KK ini, lalu KK lama yang kosong dihapus.
     */
    public function masukkan(Anggota $orang, string $hubungan): Anggota
    {
        return DB::transaction(function () use ($orang, $hubungan) {
            $orang = Anggota::whereKey($orang->id)->lockForUpdate()->firstOrFail();
            $lama = self::whereKey($orang->kartu_keluarga_id)->lockForUpdate()->firstOrFail();
            $gagal = fn (string $pesan) => ValidationException::withMessages(['anggota_id' => $pesan]);

            if ($lama->id === $this->id) {
                throw $gagal("{$orang->nama} sudah ada di KK ini.");
            }
            if ($orang->meninggal()) {
                throw $gagal("{$orang->nama} sudah meninggal.");
            }
            if ($hubungan === 'kepala') {
                throw $gagal('Kepala KK tidak bisa ditambahkan sebagai anggota keluarga.');
            }
            if ($lama->anggota()->whereKeyNot($orang->id)->exists()) {
                throw $gagal("KK {$orang->nama} masih berisi anggota lain. Pindahkan atau atur mereka dulu.");
            }

            // Lewat model agar tercatat audit.
            Tagihan::where('anggota_id', $orang->id)->get()->each->update(['kartu_keluarga_id' => $this->id]);
            // Alamat dan wilayah dikosongkan: anggota non-kepala mengikuti alamat kepala KK barunya (Anggota::lokasi).
            $orang->update(['kartu_keluarga_id' => $this->id, 'hubungan' => $hubungan,
                'alamat' => null, 'kawasan' => null, 'rw' => null, 'rt' => null]);
            $lama->update(['kepala_id' => null]);
            $lama->delete();

            return $orang;
        });
    }
}
