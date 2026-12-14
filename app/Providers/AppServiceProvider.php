<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\AuditPolicy;
use BladeUI\Icons\Factory as IconFactory;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use OwenIt\Auditing\Models\Audit;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Ikon Tabler (MIT) dan Untitled UI (boleh dipakai, tidak boleh diedarkan ulang) disimpan lokal: cukup beberapa ikon, tanpa paket tambahan.
        $this->callAfterResolving(IconFactory::class, function (IconFactory $f) {
            foreach (['tabler', 'untitledui'] as $set) {
                $f->add($set, ['path' => resource_path("svg/{$set}"), 'prefix' => $set]);
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Audit::class, AuditPolicy::class);
        RateLimiter::for('daftar-anggota', fn (Request $r) => Limit::perHour(5)->by($r->ip()));
        Gate::define('bisaLihatLaporan', fn (User $u) => $u->bisaLihatLaporan());
        // Judul, tombol, dan breadcrumb memakai label apa adanya (huruf kalimat), bukan Huruf Besar Tiap Kata.
        Resource::titleCaseModelLabel(false);
        // Pengguna 40+ sering belum selesai membaca dalam 6 detik bawaan.
        Notification::configureUsing(fn (Notification $n) => $n->duration(10000));
    }
}
