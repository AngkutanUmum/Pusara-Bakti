<?php

namespace App\Http\Middleware;

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Anggota\Pages\GantiSandi;
use App\Models\AkunAnggota;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dijalankan pada setiap permintaan panel anggota: akun dan anggotanya dimuat ulang dari database,
 * sehingga pemblokiran atau perubahan status anggota langsung berlaku pada sesi yang sedang berjalan.
 */
class AkunAnggotaAktif
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('anggota');
        $id = $guard->id();
        $akun = $id ? AkunAnggota::with('anggota')->find($id) : null;

        if (! $akun || $akun->status !== StatusAkunAnggota::Aktif || $akun->anggota?->status !== StatusAnggota::Aktif) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->to(Filament::getPanel('anggota')->getLoginUrl());
        }

        if ($akun->wajib_ganti_sandi
            && ! $request->routeIs(GantiSandi::getRouteName('anggota'), 'filament.anggota.auth.logout')) {
            return redirect()->to(GantiSandi::getUrl(panel: 'anggota'));
        }

        return $next($request);
    }
}
