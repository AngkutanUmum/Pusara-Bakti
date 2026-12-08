<?php

namespace App\Models;

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class AkunAnggota extends Authenticatable implements AuditableContract, FilamentUser, HasName
{
    use Auditable;

    protected $table = 'akun_anggota';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected array $auditExclude = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => StatusAkunAnggota::class,
            'disetujui_pada' => 'datetime',
            'wajib_ganti_sandi' => 'boolean',
            'login_terakhir' => 'datetime',
            'minta_reset_pada' => 'datetime',
        ];
    }

    /** Akun milik anggota lain yang masih Aktif dan memegang nomor ini (nomor tidak boleh dipakai). */
    public static function nomorDipakaiAnggotaAktifLain(string $noWa, ?int $kecualiAnggotaId): bool
    {
        return self::where('no_wa', $noWa)
            ->when($kecualiAnggotaId, fn (Builder $q) => $q->where('anggota_id', '!=', $kecualiAnggotaId))
            ->whereHas('anggota', fn (Builder $q) => $q->where('status', StatusAnggota::Aktif->value))
            ->exists();
    }

    /**
     * Akun milik anggota yang tidak Aktif (meninggal/pindah/nonaktif) melepas nomornya saat nomor itu dipakai
     * anggota lain, mis. penerus KK. Akun itu memang tidak bisa masuk lagi. Lewat model agar tercatat audit.
     */
    public static function lepasNomorBasi(string $noWa, int $untukAnggotaId): void
    {
        self::where('no_wa', $noWa)->where('anggota_id', '!=', $untukAnggotaId)
            ->whereHas('anggota', fn (Builder $q) => $q->where('status', '!=', StatusAnggota::Aktif->value))
            ->get()
            ->each(fn (self $akun) => $akun->update(['no_wa' => null]));
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    /** Akun anggota hanya untuk panel anggota; status aktif diperiksa middleware AkunAnggotaAktif. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'anggota';
    }

    public function getFilamentName(): string
    {
        return $this->anggota?->nama ?? $this->no_wa ?? 'Anggota';
    }
}
