<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\PembayaranService;
use OwenIt\Auditing\Models\Audit;

it('ubah_kas_mencatat_nilai_lama_baru_dan_pengguna', function () {
    $admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $this->actingAs($admin);
    $kas = KasTransaksi::factory()->create(['keluar' => 50000]);

    $kas->update(['keluar' => 75000]);

    $audit = Audit::where('auditable_type', KasTransaksi::class)
        ->where('auditable_id', $kas->id)->where('event', 'updated')->firstOrFail();
    expect((int) $audit->old_values['keluar'])->toBe(50000)
        ->and((int) $audit->new_values['keluar'])->toBe(75000)
        ->and($audit->user_id)->toBe($admin->id);
});

it('hapus_pembayaran_adalah_soft_delete_dan_tercatat', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $kode = bayarTagihanUji(Tagihan::factory()->create(['tahun' => 2019]));
    $baris = KasTransaksi::where('kode_pembayaran', $kode)->sole();
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, (int) $baris->masuk, $baris, 'hapus');

    app(PembayaranService::class)->hapus($kode);

    expect(KasTransaksi::withTrashed()->find($baris->id)->deleted_at)->not->toBeNull()
        ->and(Audit::where('auditable_type', KasTransaksi::class)
            ->where('auditable_id', $baris->id)->where('event', 'deleted')->exists())->toBeTrue();
});
it('staff_tidak_bisa_membuka_audit', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]))
        ->get('/admin/audits')->assertForbidden();

    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]))
        ->get('/admin/audits')->assertOk();
});
