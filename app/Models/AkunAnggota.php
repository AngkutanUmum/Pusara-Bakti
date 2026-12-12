<?php

namespace App\Models;

use App\Enums\StatusAkunAnggota;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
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
            'wajib_ganti_sandi' => 'boolean',
            'login_terakhir' => 'datetime',
            'minta_reset_pada' => 'datetime',
        ];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    /** Akun anggota hanya untuk panel anggota; status aktif diperiksa middleware AkunAnggotaAktif. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'anggota';
    }

    public function getFilamentName(): string
    {
        return $this->anggota?->nama ?? 'Anggota';
    }
}
