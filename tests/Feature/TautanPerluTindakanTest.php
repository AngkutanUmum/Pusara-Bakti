<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\KasusResource;
use App\Filament\Resources\PersetujuanResource;
use App\Filament\Resources\PersetujuanResource\Pages\ListPersetujuan;
use App\Models\Kasus;
use App\Models\User;
use App\Services\PersetujuanService;
use Database\Seeders\PengaturanSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(PengaturanSeeder::class));

it('tautan kasus belum diperbarui hanya menampilkan kasus berjalan yang basi', function (Peran $peran) {
    $basi = Kasus::create(kasusDasarFase3(['nomor' => 'KS-BASI', 'nama_almarhum' => 'Almarhum Basi']));
    $basi->statusLog()->create(['status' => 'dilaporkan', 'waktu' => now()->subDays(4)]);
    $segar = Kasus::create(kasusDasarFase3(['nomor' => 'KS-SEGAR', 'nama_almarhum' => 'Almarhum Segar']));
    $segar->statusLog()->create(['status' => 'dilaporkan', 'waktu' => now()->subDays(1)]);
    $tutup = Kasus::create(kasusDasarFase3(['nomor' => 'KS-TUTUP', 'nama_almarhum' => 'Almarhum Tutup', 'status' => 'ditutup']));
    $tutup->statusLog()->create(['status' => 'ditutup', 'waktu' => now()->subDays(9)]);

    $this->actingAs(User::factory()->create(['peran' => $peran]));
    $url = KasusResource::getUrl('index', ['tableFilters' => ['belum_diperbarui' => ['isActive' => '1']]]);

    $this->get($url)->assertOk()->assertSee('Almarhum Basi')->assertDontSee('Almarhum Segar')->assertDontSee('Almarhum Tutup');
})->with([Peran::Staff, Peran::AdminBendahara]);

it('tautan pengajuan ditolak menampilkan yang ditolak dan menyembunyikan yang menunggu', function (Peran $peran) {
    $svc = app(PersetujuanService::class);
    $pimpinan = User::factory()->create(['peran' => Peran::Pimpinan]);
    $staff = User::factory()->create(['peran' => $peran]);
    $tolak = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'Uraian ditolak', $staff);
    $svc->tolak($tolak, $pimpinan, 'salah');
    $svc->ajukan(JenisPersetujuan::UangDuka, 2, 'Uraian menunggu', $staff);

    $this->actingAs($staff);
    $url = PersetujuanResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'ditolak']]]);

    $this->get($url)->assertOk()->assertSee('Uraian ditolak')->assertDontSee('Uraian menunggu');
})->with([Peran::Staff, Peran::AdminBendahara]);

it('antrean Pimpinan tidak menyimpan filter dan pencarian di sesi, peran lain tetap menyimpan', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    $t = Livewire::test(ListPersetujuan::class)->instance()->getTable();
    expect($t->persistsFiltersInSession())->toBeFalse()->and($t->persistsSearchInSession())->toBeFalse();

    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $t = Livewire::test(ListPersetujuan::class)->instance()->getTable();
    expect($t->persistsFiltersInSession())->toBeTrue()->and($t->persistsSearchInSession())->toBeTrue();
});
