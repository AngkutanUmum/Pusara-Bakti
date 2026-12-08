<?php

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\KeputusanTunggakan;
use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Enums\StatusPerbaikan;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Keluarga;
use App\Models\PaketItem;
use App\Models\Perbaikan;
use App\Models\SaldoAwal;
use App\Services\KasService;
use App\Services\KasusBiayaService;
use App\Services\KasusService;
use App\Services\LaporanService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PaketItemSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Carbon;

it('alur_kasus_anggota_tidak_mampu_dari_lapor_sampai_tutup', function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    SaldoAwal::create(['akun' => AkunKas::Bsi, 'tanggal' => '2026-01-01', 'jumlah' => 20000000]);

    // Inventaris yang dibutuhkan paket.
    $keranda = Aset::create(['nama' => 'Keranda', 'jumlah' => 3]);
    $tas = Aset::create(['nama' => 'Tas peralatan', 'jumlah' => 2]);
    $celemek = Aset::create(['nama' => 'Celemek', 'jumlah' => 12]);
    $kafan = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);
    $sabun = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($kafan, JenisMutasi::Masuk, 30, Carbon::parse('2026-11-01'), 'stok awal');
    app(StokService::class)->catat($sabun, JenisMutasi::Masuk, 10, Carbon::parse('2026-11-01'), 'stok awal');

    $this->seed(PaketItemSeeder::class);
    PaketItem::where('bahan_id', $kafan->id)->update(['jumlah' => 4, 'jumlah_laki' => null, 'jumlah_perempuan' => 5]);
    PaketItem::where('bahan_id', $sabun->id)->update(['jumlah' => 2]);

    // Anggota tidak mampu dengan keluarga hidup.
    $anggota = Anggota::factory()->create(['nama' => 'Ibu Sari', 'status_ekonomi' => StatusEkonomi::TidakMampu, 'tahun_gabung' => 2015]);
    $anak = Keluarga::create(['anggota_id' => $anggota->id, 'nama' => 'Anak Sari', 'hubungan' => 'anak']);

    $kasus = app(KasusService::class)->buat([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $anggota->id, 'jenis_kelamin' => 'P',
        'tanggal_meninggal' => '2026-12-03', 'tanggal_lapor' => '2026-12-03',
        'pelapor_nama' => 'Anak Sari', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU Rekanan',
        'pb_memandikan' => true, 'pb_mengkafani' => true,
    ]);
    expect($kasus->uang_duka_nominal)->toBe(1100000)->and($kasus->status_ekonomi)->toBe(StatusEkonomi::TidakMampu);
    $kasus->update(['santunan_nominal' => 500000]);

    $svc = app(KasusService::class);
    $svc->ubahStatus($kasus, StatusKasus::Pengurusan);
    expect($svc->siapkanPaket($kasus))->toBeGreaterThan(0);
    $kainKafan = $kasus->items()->where('bahan_id', $kafan->id)->firstOrFail();
    expect($kainKafan->jumlah_rencana)->toBe(5); // jumlah_perempuan, bukan jumlah umum
    expect($svc->periksaKetersediaan($kasus))->toBe([]);
    $svc->berangkat($kasus);
    expect($svc->sudahBerangkat($kasus))->toBeTrue();
    $svc->ubahStatus($kasus, StatusKasus::Pengiriman);
    $svc->ubahStatus($kasus, StatusKasus::Dimakamkan);

    $saldoSebelum = app(KasService::class)->saldo(null, Carbon::parse('2026-12-31'));
    $biaya = app(KasusBiayaService::class);
    setujuiBayarKasusUji($kasus); // Fase 4: uang duka dan santunan wajib disetujui Pimpinan
    $biaya->bayarUangDuka($kasus, Carbon::parse('2026-12-04'), AkunKas::Bsi);
    $biaya->bayarSantunan($kasus, Carbon::parse('2026-12-04'), AkunKas::Bsi);
    $biaya->catatBiayaLapangan($kasus, 'TPU', 300000, Carbon::parse('2026-12-04'), AkunKas::Tunai);
    $biaya->catatBiayaLapangan($kasus, 'Bensin', 75000, Carbon::parse('2026-12-04'), AkunKas::Tunai);
    expect(app(KasService::class)->saldo(null, Carbon::parse('2026-12-31')))->toBe($saldoSebelum - (1100000 + 500000 + 300000 + 75000));

    // Penutupan: aset (Keranda 1 rusak) dan bahan terpakai.
    $terpakai = [$kafan->id => 4, $sabun->id => 1];
    foreach ($kasus->items()->get() as $item) {
        if ($item->jenis === 'aset') {
            $rusak = $item->aset_id === $keranda->id ? 1 : 0;
            $svc->catatPengembalianAset($item, $item->jumlah_dibawa - $rusak, $rusak, 0);
        } else {
            $svc->catatBahanTerpakai($item, $terpakai[$item->bahan_id] ?? 0);
        }
    }
    $svc->tutup($kasus, KeputusanTunggakan::TidakAda, null, $anak);

    expect($kafan->stok())->toBe(30 - 4)
        ->and($sabun->stok())->toBe(10 - 1)
        ->and($keranda->fresh()->jumlah_rusak)->toBe(1)
        ->and($tas->fresh()->jumlah_rusak)->toBe(0)
        ->and($celemek->fresh()->jumlah_rusak)->toBe(0)
        ->and(Perbaikan::where('aset_id', $keranda->id)->count())->toBe(1)
        ->and(Perbaikan::where('aset_id', $keranda->id)->first()->status)->toBe(StatusPerbaikan::Direncanakan)
        ->and($anggota->fresh()->status)->toBe(StatusAnggota::Meninggal)
        ->and($kasus->fresh()->status)->toBe(StatusKasus::Ditutup);

    $baru = Anggota::where('pewaris_dari_id', $anggota->id)->firstOrFail();
    expect($baru->status)->toBe(StatusAnggota::Aktif)->and($baru->nama)->toBe('Anak Sari');

    $laporan = app(LaporanService::class);
    $r = $laporan->ringkasan(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
    expect($r['pengeluaran'])->toMatchArray(['Uang Duka' => 1100000, 'Santunan Tidak Mampu' => 500000, 'TPU' => 300000, 'Bensin' => 75000]);

    $rekap = $laporan->rekapKasus(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
    expect($rekap['jumlah_per_jenis']['anggota_utama'])->toBe(1)
        ->and($rekap['uang_duka'])->toBe(1100000)
        ->and($rekap['santunan'])->toBe(500000)
        ->and($rekap['biaya_lapangan'])->toBe(375000);
});
