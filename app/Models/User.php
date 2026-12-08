<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Peran;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'peran',
        'no_wa',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'peran' => Peran::class,
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->peran instanceof Peran;
    }

    public function bisaUbah(): bool
    {
        return in_array($this->peran, [Peran::AdminBendahara, Peran::Staff], true);
    }

    public function bisaHapus(): bool
    {
        return $this->peran === Peran::AdminBendahara;
    }

    public function bisaKelolaKas(): bool
    {
        return $this->peran === Peran::AdminBendahara;
    }

    public function bisaLihatLaporan(): bool
    {
        return in_array($this->peran, [Peran::AdminBendahara, Peran::Pimpinan], true);
    }
}
