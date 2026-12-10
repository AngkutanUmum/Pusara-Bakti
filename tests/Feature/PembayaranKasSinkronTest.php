<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\PembayaranResource\Pages\CreatePembayaran;
use App\Filament\Resources\PembayaranResource\Pages\EditPembayaran;
use App\Filament\Resources\PembayaranResource\Pages\ListPembayaran;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use App\Models\User;
use App\Services\PembayaranService;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function bayar(): Pembayaran
{
    test()->seed(TarifIuranSeeder::class);
    $s = new PembayaranService;
    $t = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);

    return $s->catat($t, now(), $s->pecah(TarifIuran::untukTahun(2019), 125000), AkunKas::Bsi);
}

it('hapus_pembayaran_butuh_persetujuan_koreksi_kas_lalu_restore_memulihkan_kas', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $p = bayar();

    // Tanpa persetujuan: tombol hapus tidak menghapus apa pun (pembayaran dan kas tetap).
    Livewire::test(ListPembayaran::class)->callTableAction('delete', $p);
    expect($p->fresh()->trashed())->toBeFalse()->and(KasTransaksi::count())->toBe(1);

    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 125000, KasTransaksi::first(), 'hapus');
    Livewire::test(ListPembayaran::class)->callTableAction('delete', $p);
    expect($p->fresh()->trashed())->toBeTrue()
        ->and(KasTransaksi::count())->toBe(0)->and(KasTransaksi::onlyTrashed()->count())->toBe(1);

    $p->restore();
    expect(KasTransaksi::count())->toBe(1);
});

it('ubah_pembayaran_lewat_form_menyinkronkan_kas', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $p = bayar();

    Livewire::test(EditPembayaran::class, ['record' => $p->id])
        ->assertFormFieldIsDisabled('iuran')
        ->assertFormFieldIsDisabled('infaq_yayasan')
        ->assertFormFieldIsDisabled('infaq_pb')
        ->assertFormFieldIsDisabled('tanggal')
        ->fillForm(['iuran' => 1000, 'infaq_pb' => 0, 'tanggal' => '2024-05-05', 'tahap' => 2])
        ->call('save')->assertHasNoFormErrors();

    // Nominal dan tanggal terkunci: nilai kiriman form diabaikan; tahap tetap ikut ke uraian kas.
    $k = KasTransaksi::first();
    expect($p->fresh()->jumlah)->toBe(125000)
        ->and($k->masuk)->toBe(125000)->and($k->tanggal->toDateString())->toBe(now()->toDateString())
        ->and($k->uraian)->toContain('tahap 2');
});

it('pilihan_tagihan_dicari_per_ketikan_dengan_sisa_dari_satu_query', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $p = bayar();
    $t = $p->tagihan;
    $t->update(['jumlah' => 200000]);
    Tagihan::factory()->count(5)->create(['tahun' => 2020]);

    $hasil = collect(Livewire::test(CreatePembayaran::class)
        ->instance()->getFormSelectSearchResults('data.tagihan_id', $t->anggota->nama))
        ->pluck('label', 'value');

    expect($hasil->keys()->all())->toContain($t->id)->and($hasil->count())->toBeLessThan(6)
        ->and($hasil[$t->id])->toContain('sisa Rp75.000');
});

it('terbayar_memakai_jumlah_termuat_tanpa_query_tambahan', function () {
    $p = bayar();
    $t = Tagihan::denganTerbayar()->find($p->tagihan_id);

    DB::enableQueryLog();
    $t->terbayar();
    $t->sisa();
    $t->lunas();
    expect(DB::getQueryLog())->toBeEmpty()
        ->and($t->terbayar())->toBe(125000);
});

it('ubah_tagihan_pembayaran_memperbarui_anggota_dan_uraian_kas', function () {
    $p = bayar();
    $lain = Tagihan::factory()->create(['tahun' => 2020, 'jumlah' => 125000]);

    $p->update(['tagihan_id' => $lain->id]);

    $k = KasTransaksi::first();
    expect($k->anggota_id)->toBe($lain->anggota_id)->and($k->uraian)->toContain('2020');
});

it('tagihan_diputihkan_tidak_bisa_dibayar_lewat_form_maupun_service', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $t = Tagihan::factory()->create(['tahun' => 2020, 'diputihkan_pada' => now()]);

    $hasil = Livewire::test(CreatePembayaran::class)->instance()->getFormSelectSearchResults('data.tagihan_id', $t->anggota->nama);
    expect($hasil)->toBeEmpty();

    expect(fn () => app(PembayaranService::class)->catat($t, today(), ['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000], AkunKas::Bsi))
        ->toThrow(ValidationException::class);
    expect(Pembayaran::count())->toBe(0)->and(KasTransaksi::count())->toBe(0);
});
