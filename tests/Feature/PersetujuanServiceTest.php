<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Exceptions\PersetujuanException;
use App\Filament\Pages\PengaturanPersetujuan;
use App\Filament\Resources\PersetujuanResource;
use App\Filament\Resources\PersetujuanResource\Pages\ListPersetujuan;
use App\Models\Bahan;
use App\Models\PengaturanPersetujuan as Pengaturan;
use App\Models\Persetujuan;
use App\Models\User;
use App\Services\PersetujuanService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

beforeEach(function () {
    $this->svc = app(PersetujuanService::class);
});

function penggunaPst(Peran $peran, array $attr = []): User
{
    return User::factory()->create($attr + ['peran' => $peran]);
}

function disetujuiPst(JenisPersetujuan $jenis, int $jumlah, $subjek = null): Persetujuan
{
    $svc = app(PersetujuanService::class);
    $p = $svc->ajukan($jenis, $jumlah, 'uji', penggunaPst(Peran::Staff), $subjek);
    $svc->setujui($p, penggunaPst(Peran::Pimpinan));

    return $p->fresh();
}

it('migrasi mengisi 6 pengaturan: wajib, batas 0', function () {
    expect(Pengaturan::count())->toBe(6)
        ->and(Pengaturan::where('wajib', false)->count())->toBe(0)
        ->and(Pengaturan::where('batas_nominal', '!=', 0)->count())->toBe(0);
});

it('uang_duka dan santunan wajib walau pengaturan dimatikan', function () {
    Pengaturan::query()->update(['wajib' => false, 'batas_nominal' => 1_000_000]);

    expect($this->svc->perluPersetujuan(JenisPersetujuan::UangDuka, 1))->toBeTrue()
        ->and($this->svc->perluPersetujuan(JenisPersetujuan::Santunan, 1))->toBeTrue()
        ->and($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 5_000_000))->toBeFalse();
});

it('jenis lain wajib hanya bila jumlah di atas batas_nominal', function () {
    Pengaturan::where('jenis', 'pengadaan')->update(['wajib' => true, 'batas_nominal' => 500_000]);

    expect($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 500_000))->toBeFalse()
        ->and($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 500_001))->toBeTrue();
});

it('pengaturan yang hilang dianggap wajib', function () {
    Pengaturan::where('jenis', 'perbaikan')->delete();

    expect($this->svc->perluPersetujuan(JenisPersetujuan::Perbaikan, 1))->toBeTrue();
});

it('ajukan mencatat pemohon, subjek, dan status menunggu', function () {
    $staff = penggunaPst(Peran::Staff);
    $b = Bahan::create(['nama' => 'Kain kafan']);
    $p = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 300_000, 'Beli kain', $staff, $b);

    expect($p->status)->toBe(StatusPersetujuan::Menunggu)
        ->and($p->diajukan_oleh)->toBe($staff->id)
        ->and($p->diajukan_pada)->not->toBeNull()
        ->and($p->subjek->is($b))->toBeTrue();
    expect(fn () => $this->svc->ajukan(JenisPersetujuan::Pengadaan, 0, 'x', $staff))
        ->toThrow(PersetujuanException::class);
});

it('Admin tidak bisa menyetujui', function () {
    $p = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'x', penggunaPst(Peran::Staff));

    expect(fn () => $this->svc->setujui($p, penggunaPst(Peran::AdminBendahara)))->toThrow(PersetujuanException::class);
    expect(fn () => $this->svc->tolak($p, penggunaPst(Peran::AdminBendahara), 'tidak'))->toThrow(PersetujuanException::class);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Menunggu);
});

it('Staff tidak bisa menyetujui', function () {
    $p = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'x', penggunaPst(Peran::Staff));

    expect(fn () => $this->svc->setujui($p, penggunaPst(Peran::Staff)))->toThrow(PersetujuanException::class);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Menunggu);
});

it('semua Pimpinan bisa memutuskan, hanya sekali', function () {
    $p1 = penggunaPst(Peran::Pimpinan);
    $p2 = penggunaPst(Peran::Pimpinan);
    $a = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'x', penggunaPst(Peran::Staff));
    $b = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'y', penggunaPst(Peran::Staff));

    $this->svc->setujui($a, $p1, 'ok');
    $this->svc->setujui($b, $p2);

    expect($a->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($a->fresh()->diputuskan_oleh)->toBe($p1->id)
        ->and($a->fresh()->catatan_keputusan)->toBe('ok')
        ->and($b->fresh()->diputuskan_oleh)->toBe($p2->id);
    expect(fn () => $this->svc->setujui($a, $p2))->toThrow(PersetujuanException::class);
    expect(fn () => $this->svc->tolak($a, $p2, 'berubah pikiran'))->toThrow(PersetujuanException::class);
    expect($a->fresh()->diputuskan_oleh)->toBe($p1->id);
});

it('tolak wajib catatan', function () {
    $p = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'x', penggunaPst(Peran::Staff));
    $pim = penggunaPst(Peran::Pimpinan);

    expect(fn () => $this->svc->tolak($p, $pim, '  '))->toThrow(PersetujuanException::class);
    $this->svc->tolak($p, $pim, 'Terlalu mahal');

    expect($p->fresh()->status)->toBe(StatusPersetujuan::Ditolak)
        ->and($p->fresh()->catatan_keputusan)->toBe('Terlalu mahal');
});

it('pakai mengembalikan null bila tidak perlu persetujuan', function () {
    Pengaturan::where('jenis', 'pengadaan')->update(['batas_nominal' => 1_000]);

    expect($this->svc->pakai(JenisPersetujuan::Pengadaan, 1_000, null, null))->toBeNull();
});

it('pakai menandai terpakai dan kedua kalinya gagal', function () {
    $b = Bahan::create(['nama' => 'Kain']);
    $p = disetujuiPst(JenisPersetujuan::Pengadaan, 500, $b);

    $hasil = DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 500, $p->id, $b));

    expect($hasil->id)->toBe($p->id)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai)
        ->and($p->fresh()->terpakai_pada)->not->toBeNull();
    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 500, $p->id, $b)))
        ->toThrow(PersetujuanDiperlukanException::class);
    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 500, null, $b)))
        ->toThrow(PersetujuanDiperlukanException::class);
});

it('pakai dengan jumlah lebih besar dari disetujui gagal', function () {
    $p = disetujuiPst(JenisPersetujuan::Perbaikan, 500);

    try {
        DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Perbaikan, 501, $p->id, null));
        $this->fail('harus melempar');
    } catch (PersetujuanDiperlukanException $e) {
        expect($e->jenis)->toBe(JenisPersetujuan::Perbaikan)
            ->and($e->jumlah)->toBe(501)
            ->and($e->subjek)->toBeNull()
            ->and($e->getMessage())->toContain('melebihi');
    }
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Disetujui);
});

it('pakai dengan jumlah lebih kecil berhasil', function () {
    $p = disetujuiPst(JenisPersetujuan::Perbaikan, 500);

    DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Perbaikan, 499, $p->id, null));

    expect($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('pakai menolak persetujuan dengan jenis atau subjek berbeda', function () {
    $b1 = Bahan::create(['nama' => 'Kain']);
    $b2 = Bahan::create(['nama' => 'Kapas']);
    $p = disetujuiPst(JenisPersetujuan::Pengadaan, 500, $b1);

    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Perbaikan, 100, $p->id, $b1)))
        ->toThrow(PersetujuanDiperlukanException::class);
    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 100, $p->id, $b2)))
        ->toThrow(PersetujuanDiperlukanException::class);
    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 100, $p->id, null)))
        ->toThrow(PersetujuanDiperlukanException::class);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Disetujui);
});

it('pakai mencari otomatis persetujuan milik subjek yang sama dan tidak memakai milik subjek lain', function () {
    $b1 = Bahan::create(['nama' => 'Kain']);
    $b2 = Bahan::create(['nama' => 'Kapas']);
    $milikB2 = disetujuiPst(JenisPersetujuan::Pengadaan, 1_000, $b2);

    try {
        DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 100, null, $b1));
        $this->fail('harus melempar');
    } catch (PersetujuanDiperlukanException $e) {
        expect($e->subjek->is($b1))->toBeTrue()->and($e->jenis)->toBe(JenisPersetujuan::Pengadaan);
    }
    expect($milikB2->fresh()->status)->toBe(StatusPersetujuan::Disetujui);

    $kecil = disetujuiPst(JenisPersetujuan::Pengadaan, 50, $b1);
    $lama = disetujuiPst(JenisPersetujuan::Pengadaan, 200, $b1);
    $baru = disetujuiPst(JenisPersetujuan::Pengadaan, 300, $b1);

    $hasil = DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 100, null, $b1));

    expect($hasil->id)->toBe($lama->id)
        ->and($kecil->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($baru->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($milikB2->fresh()->status)->toBe(StatusPersetujuan::Disetujui);
});

it('pakai otomatis tanpa subjek hanya memakai persetujuan tanpa subjek', function () {
    $b = Bahan::create(['nama' => 'Kain']);
    disetujuiPst(JenisPersetujuan::SetoranYayasan, 1_000, $b);

    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::SetoranYayasan, 100, null, null)))
        ->toThrow(PersetujuanDiperlukanException::class);

    $tanpa = disetujuiPst(JenisPersetujuan::SetoranYayasan, 1_000);
    expect(DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::SetoranYayasan, 100, null, null))->id)->toBe($tanpa->id);
});

it('pakai otomatis memilih persetujuan terkecil yang cukup, bukan yang tertua', function () {
    $b = Bahan::create(['nama' => 'Kain']);
    $besarLama = disetujuiPst(JenisPersetujuan::Pengadaan, 5_000, $b);
    $pasBaru = disetujuiPst(JenisPersetujuan::Pengadaan, 150, $b);

    $hasil = DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 100, null, $b));

    expect($hasil->id)->toBe($pasBaru->id)
        ->and($besarLama->fresh()->status)->toBe(StatusPersetujuan::Disetujui);
});

it('pakai tidak memakai persetujuan yang masih menunggu', function () {
    $p = $this->svc->ajukan(JenisPersetujuan::UangDuka, 100, 'x', penggunaPst(Peran::Staff));

    expect(fn () => DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::UangDuka, 100, $p->id, null)))
        ->toThrow(PersetujuanDiperlukanException::class);
});

it('rollback transaksi pemanggil mengembalikan persetujuan ke disetujui', function () {
    $p = disetujuiPst(JenisPersetujuan::Perbaikan, 500);

    $dipakai = null;
    $tertangkap = null;
    try {
        DB::transaction(function () use ($p, &$dipakai) {
            $dipakai = $this->svc->pakai(JenisPersetujuan::Perbaikan, 500, $p->id, null);
            throw new RuntimeException('penulisan kas gagal');
        });
    } catch (RuntimeException $e) {
        $tertangkap = $e;
    }

    // Pastikan yang tertangkap adalah galat sisipan (bukan PersetujuanDiperlukanException) dan pakai sempat berhasil.
    expect($tertangkap)->not->toBeInstanceOf(PersetujuanDiperlukanException::class)
        ->and($tertangkap?->getMessage())->toBe('penulisan kas gagal')
        ->and($dipakai?->id)->toBe($p->id)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($p->fresh()->terpakai_pada)->toBeNull();
});

it('pengaturan hanya bisa diubah Admin dan berlaku untuk pengajuan berikutnya', function () {
    expect(fn () => $this->svc->ubahPengaturan(JenisPersetujuan::Pengadaan, false, 0, penggunaPst(Peran::Staff)))
        ->toThrow(PersetujuanException::class);
    expect(fn () => $this->svc->ubahPengaturan(JenisPersetujuan::Pengadaan, false, 0, penggunaPst(Peran::Pimpinan)))
        ->toThrow(PersetujuanException::class);
    expect($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 1))->toBeTrue();

    $admin = penggunaPst(Peran::AdminBendahara);
    $this->svc->ubahPengaturan(JenisPersetujuan::Pengadaan, true, 1_000_000, $admin);
    expect($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 1_000_000))->toBeFalse()
        ->and($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 1_000_001))->toBeTrue();

    $this->svc->ubahPengaturan(JenisPersetujuan::Pengadaan, false, 0, $admin);
    expect($this->svc->perluPersetujuan(JenisPersetujuan::Pengadaan, 5_000_000))->toBeFalse();

    // uang_duka/santunan tidak bisa dimatikan.
    expect(fn () => $this->svc->ubahPengaturan(JenisPersetujuan::UangDuka, false, 0, $admin))
        ->toThrow(PersetujuanException::class);
    expect(Audit::where('auditable_type', Pengaturan::class)->count())->toBeGreaterThan(0);
});

it('halaman pengaturan hanya untuk Admin dan menyimpan perubahan', function () {
    $this->actingAs(penggunaPst(Peran::Staff));
    expect(PengaturanPersetujuan::canAccess())->toBeFalse();
    $this->actingAs(penggunaPst(Peran::Pimpinan));
    expect(PengaturanPersetujuan::canAccess())->toBeFalse();

    $this->get('/admin/pengaturan-persetujuan')->assertForbidden();

    $this->actingAs(penggunaPst(Peran::AdminBendahara));
    $this->get('/admin/pengaturan-persetujuan')->assertOk()->assertSee('Uang duka');
    $this->get('/admin/persetujuan')->assertOk();
    Livewire::test(PengaturanPersetujuan::class)
        ->set('data.pengadaan.wajib', true)
        ->set('data.pengadaan.batas_nominal', 750000)
        ->set('data.uang_duka.wajib', false)
        ->call('simpan')
        ->assertHasNoErrors();

    expect(Pengaturan::where('jenis', 'pengadaan')->value('batas_nominal'))->toBe(750000)
        ->and(Pengaturan::where('jenis', 'uang_duka')->first()->wajib)->toBeTrue();
});

it('batalkan', function () {
    $staff = penggunaPst(Peran::Staff);
    $lain = penggunaPst(Peran::Staff);
    $admin = penggunaPst(Peran::AdminBendahara);
    $p = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'x', $staff);

    expect(fn () => $this->svc->batalkan($p, $lain))->toThrow(PersetujuanException::class);
    $this->svc->batalkan($p, $staff);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Dibatalkan);
    expect(fn () => $this->svc->batalkan($p, $staff))->toThrow(PersetujuanException::class);

    // Disetujui belum terpakai: pemohon tidak bisa, Admin bisa.
    $q = disetujuiPst(JenisPersetujuan::Pengadaan, 100);
    expect(fn () => $this->svc->batalkan($q, $q->pemohon))->toThrow(PersetujuanException::class);
    $this->svc->batalkan($q, $admin);
    expect($q->fresh()->status)->toBe(StatusPersetujuan::Dibatalkan);

    // Terpakai: Admin pun tidak bisa.
    $r = disetujuiPst(JenisPersetujuan::Pengadaan, 100);
    DB::transaction(fn () => $this->svc->pakai(JenisPersetujuan::Pengadaan, 100, $r->id, null));
    expect(fn () => $this->svc->batalkan($r, $admin))->toThrow(PersetujuanException::class);
});

it('antrean: Pimpinan melihat yang menunggu dan bisa menyetujui; staff hanya miliknya', function () {
    $staff = penggunaPst(Peran::Staff);
    $lain = penggunaPst(Peran::Staff);
    $milik = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'milik staff', $staff);
    $orang = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 200, 'milik lain', $lain);

    $this->actingAs(penggunaPst(Peran::Pimpinan));
    Livewire::test(ListPersetujuan::class)
        ->assertCanSeeTableRecords([$milik, $orang])
        ->assertTableActionVisible('setujui', $milik)
        ->assertTableActionHidden('batalkan', $milik)
        ->callTableAction('setujui', $milik)
        ->callTableAction('tolak', $orang, ['catatan' => 'Tidak perlu']);
    expect($milik->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($orang->fresh()->status)->toBe(StatusPersetujuan::Ditolak);

    $p = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 300, 'baru', $staff);
    $q = $this->svc->ajukan(JenisPersetujuan::Pengadaan, 300, 'baru lain', $lain);
    $this->actingAs($staff);
    Livewire::test(ListPersetujuan::class)
        ->assertCanSeeTableRecords([$p])
        ->assertCanNotSeeTableRecords([$q])
        ->assertTableActionHidden('setujui', $p)
        ->callTableAction('batalkan', $p);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Dibatalkan);
});

it('Admin melihat semua pengajuan dan bisa membatalkan persetujuan yang belum terpakai', function () {
    $q = disetujuiPst(JenisPersetujuan::Pengadaan, 100);

    $this->actingAs(penggunaPst(Peran::AdminBendahara));
    Livewire::test(ListPersetujuan::class)
        ->assertCanSeeTableRecords([$q])
        ->assertTableActionHidden('setujui', $q)
        ->callTableAction('batalkan', $q);
    expect($q->fresh()->status)->toBe(StatusPersetujuan::Dibatalkan);
});

it('kirim pengingat membuka wa.me ke Pimpinan yang punya nomor', function () {
    penggunaPst(Peran::Pimpinan, ['name' => 'Pak Ketua', 'no_wa' => '+6281200000009']);
    penggunaPst(Peran::Pimpinan, ['name' => 'Tanpa Nomor', 'no_wa' => null]);
    $this->svc->ajukan(JenisPersetujuan::Pengadaan, 100, 'x', penggunaPst(Peran::Staff));

    $tautan = PersetujuanResource::tautanPengingat();
    expect($tautan)->toHaveCount(1)
        ->and(array_values($tautan)[0])->toStartWith('https://wa.me/6281200000009?text=');

    $this->actingAs(penggunaPst(Peran::AdminBendahara));
    Livewire::test(ListPersetujuan::class)->assertActionVisible('pengingat');
    $this->actingAs(penggunaPst(Peran::Staff));
    Livewire::test(ListPersetujuan::class)->assertActionHidden('pengingat');
});
