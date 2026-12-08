<?php

use App\Enums\Peran;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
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
    $t = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);
    $p = Pembayaran::create([
        'tagihan_id' => $t->id, 'tanggal' => '2024-01-05',
        'iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000,
    ]);

    $p->delete();

    expect(Pembayaran::withTrashed()->find($p->id)->deleted_at)->not->toBeNull()
        ->and(Audit::where('auditable_type', Pembayaran::class)
            ->where('auditable_id', $p->id)->where('event', 'deleted')->exists())->toBeTrue();
});

it('staff_tidak_bisa_membuka_audit', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]))
        ->get('/admin/audits')->assertForbidden();

    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]))
        ->get('/admin/audits')->assertOk();
});
