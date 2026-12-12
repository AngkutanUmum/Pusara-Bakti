<?php

namespace App\Services;

use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\MakamJenis;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Enums\StatusPersetujuan;
use App\Enums\SumberItem;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\PemakaianAset;
use App\Models\Pengaturan;
use App\Models\Persetujuan;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class KasusService
{
    public function __construct(private PemakaianAsetService $pemakaian, private StokService $stok) {}

    public function buat(array $data): Kasus
    {
        // Kolom yang dihitung sistem tidak boleh diisi dari luar.
        $barang = $data['barang'] ?? [];
        unset($data['nomor'], $data['status'], $data['status_ekonomi'], $data['uang_duka_nominal'], $data['biaya_non_anggota_nominal'], $data['jenis_almarhum'], $data['barang']);
        $data['tanggal_lapor'] = Carbon::parse($data['tanggal_lapor'] ?? today())->toDateString();

        $this->validasiDasar($data);

        // Almarhum anggota = almarhum_id terisi; kosong = bukan anggota (nama diisi manual).
        if (blank($data['almarhum_id'] ?? null) && blank($data['nama_almarhum'] ?? null)) {
            throw ValidationException::withMessages(['nama_almarhum' => 'Nama almarhum wajib diisi untuk bukan anggota.']);
        }

        return DB::transaction(function () use ($data, $barang) {
            $anggota = null;
            if (filled($data['almarhum_id'] ?? null)) {
                $anggota = Anggota::with('kartuKeluarga.kepala')->lockForUpdate()->find($data['almarhum_id'])
                    ?? throw ValidationException::withMessages(['almarhum_id' => 'Anggota tidak ditemukan.']);
                if ($anggota->meninggal()) {
                    throw ValidationException::withMessages(['almarhum_id' => 'Anggota ini sudah tercatat meninggal.']);
                }
                if ($ada = Kasus::where('almarhum_id', $anggota->id)->first()) {
                    throw ValidationException::withMessages(['almarhum_id' => "Almarhum ini sudah punya kasus {$ada->nomor}."]);
                }
                $data['nama_almarhum'] = filled($data['nama_almarhum'] ?? null) ? $data['nama_almarhum'] : $anggota->nama;
                // Snapshot alamat saat wafat; kolom kosong milik tanggungan diambil dari kepala.
                $data = array_merge($data, $anggota->lokasi());
            } else {
                $data['almarhum_id'] = null;
            }

            $data['nomor'] = $this->nomorBerikut((int) substr($data['tanggal_lapor'], 0, 4));
            $data['status'] = StatusKasus::Dilaporkan;
            // Status ekonomi yang berlaku = milik kepala KK saat ini.
            $data['status_ekonomi'] = $anggota?->kartuKeluarga->kepala->status_ekonomi ?? StatusEkonomi::Biasa;
            $data['uang_duka_nominal'] = $anggota === null ? 0 : $this->nominalUangDuka($data['makam_jenis']);
            $data['biaya_non_anggota_nominal'] = $anggota === null ? Pengaturan::nilai('biaya_non_anggota') : 0;

            $kasus = Kasus::create($data);
            $kasus->statusLog()->create(['status' => StatusKasus::Dilaporkan, 'waktu' => now(), 'user_id' => Auth::id()]);
            $this->simpanBarang($kasus, $barang);

            return $kasus->refresh();
        });
    }

    public function perbarui(Kasus $kasus, array $data): Kasus
    {
        return DB::transaction(function () use ($kasus, $data) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);
            if ($kasus->status === StatusKasus::Ditutup) {
                throw new LogicException('Kasus yang sudah ditutup tidak bisa diubah.');
            }

            // Kolom yang dikelola sistem tidak diubah lewat sini.
            unset($data['nomor'], $data['status'], $data['status_ekonomi'], $data['uang_duka_nominal'], $data['biaya_non_anggota_nominal'],
                $data['jenis_almarhum'], $data['almarhum_id']);

            if (array_key_exists('jenis_kelamin', $data) && blank($data['jenis_kelamin'])) {
                throw ValidationException::withMessages(['jenis_kelamin' => 'Jenis kelamin wajib diisi.']);
            }
            if (isset($data['tanggal_meninggal']) && Carbon::parse($data['tanggal_meninggal'])->isFuture()) {
                throw ValidationException::withMessages(['tanggal_meninggal' => 'Tanggal meninggal tidak boleh di masa depan.']);
            }

            $kasus->fill($data);
            if ($kasus->isDirty('makam_jenis') && ! $kasus->bukanAnggota() && ! $kasus->uangDukaDibayar()) {
                $kasus->uang_duka_nominal = $this->nominalUangDuka($kasus->makam_jenis->value);
            }
            $kasus->save();

            return $kasus;
        });
    }

    /** Hapus-lunak kasus yang belum berangkat dan belum punya kas; mengembalikan true bila berhasil. */
    public function hapus(Kasus $kasus): bool
    {
        return DB::transaction(function () use ($kasus) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);

            if ($this->sudahBerangkat($kasus) || $kasus->kasTransaksi()->exists()) {
                throw ValidationException::withMessages([
                    'kasus' => 'Kasus ini tidak bisa dihapus karena tim sudah berangkat atau sudah ada transaksi kas. Koreksi lewat menu Kas dan penutupan kasus.',
                ]);
            }

            $kasus->items()->get()->each->delete();
            $kasus->delete();

            return true;
        });
    }

    /** Koreksi salinan status_ekonomi pada kasus (khusus Admin; otorisasi di lapisan Filament). */
    public function koreksiStatusEkonomi(Kasus $kasus, StatusEkonomi $baru): Kasus
    {
        return DB::transaction(function () use ($kasus, $baru) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);
            $kasus->status_ekonomi = $baru;
            $kasus->save();

            return $kasus;
        });
    }

    public function ubahStatus(Kasus $kasus, StatusKasus $baru, ?string $catatan = null): Kasus
    {
        return DB::transaction(function () use ($kasus, $baru, $catatan) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);

            if ($baru === StatusKasus::Ditutup) {
                throw new LogicException('Kasus hanya bisa ditutup lewat penutupan kasus.');
            }
            if ($baru->urutan() <= $kasus->status->urutan()) {
                throw new LogicException('Status kasus hanya bisa maju.');
            }
            // Berangkat = masuk (atau melompati) Pengiriman: aset gudang dicatat di pemakaian_aset dulu.
            if ($baru->urutan() >= StatusKasus::Pengiriman->urutan() && ! $this->sudahBerangkat($kasus)) {
                $this->berangkat($kasus);
            }

            $kasus->status = $baru;
            $kasus->save();
            $kasus->statusLog()->create(['status' => $baru, 'waktu' => now(), 'user_id' => Auth::id(), 'catatan' => $catatan]);

            return $kasus;
        });
    }

    /**
     * Barang kasus dari isian form: kunci "aset:ID" / "bahan:ID" => jumlah; kosong/0 tidak disimpan. Ambulans dan tandu
     * (nama dari config dasbor) ikut otomatis 1 bila butuh_ambulans / butuh_tandu dicentang dan belum diisi.
     *
     * @param  array<string, mixed>  $barang
     */
    private function simpanBarang(Kasus $kasus, array $barang): void
    {
        $otomatis = ['butuh_ambulans' => config('dasbor.ambulans_aset'), 'butuh_tandu' => config('dasbor.tandu_aset')];
        foreach ($otomatis as $kolom => $nama) {
            if ($kasus->{$kolom} && ($a = Aset::where('nama', $nama)->first())
                && blank($barang["aset:{$a->id}"] ?? null) && blank($barang["aset_{$a->id}"] ?? null)) {
                $barang["aset:{$a->id}"] = 1;
            }
        }

        foreach ($barang as $kunci => $jumlah) {
            [$jenis, $id] = array_pad(preg_split('/[:_]/', (string) $kunci, 2), 2, null); // "aset:5" atau "aset_5" (kunci form)
            $jumlah = filter_var($jumlah, FILTER_VALIDATE_INT);
            if ($jumlah === false || $jumlah <= 0) {
                continue; // kosong/0 = tidak dipakai
            }
            $model = match ($jenis) {
                'aset' => Aset::find($id),
                'bahan' => Bahan::where('aktif', true)->find($id),
                default => null,
            };
            if ($model !== null) {
                $kasus->items()->create([$jenis.'_id' => $model->id, 'sumber' => SumberItem::Gudang, 'jumlah' => $jumlah]);
            }
        }
    }

    public function ubahItem(KasusItem $item, array $data): KasusItem
    {
        return DB::transaction(function () use ($item, $data) {
            $item = $this->kunciItemTerbuka($item);

            if (array_key_exists('jumlah', $data)) {
                if (filter_var($data['jumlah'], FILTER_VALIDATE_INT) === false || (int) $data['jumlah'] < 1) {
                    throw ValidationException::withMessages(['jumlah' => 'Jumlah minimal 1. Hapus barang bila tidak dipakai.']);
                }
                $item->jumlah = (int) $data['jumlah'];
            }
            if (array_key_exists('sumber', $data)) {
                $item->sumber = SumberItem::tryFrom($data['sumber'] instanceof SumberItem ? $data['sumber']->value : (string) $data['sumber'])
                    ?? throw ValidationException::withMessages(['sumber' => 'Sumber tidak valid.']);
            }
            $item->save();

            return $item;
        });
    }

    /** Menambah barang ke kasus sebelum berangkat. */
    public function tambahItem(Kasus $kasus, string $kunci, int $jumlah, SumberItem $sumber = SumberItem::Gudang): ?KasusItem
    {
        return DB::transaction(function () use ($kasus, $kunci, $jumlah, $sumber) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);
            $this->pastikanTerbuka($kasus);
            if ($this->sudahBerangkat($kasus)) {
                throw new LogicException('Barang tidak bisa diubah setelah berangkat.');
            }
            $sebelum = $kasus->items()->max('id');
            $this->simpanBarang($kasus, [$kunci => $jumlah]);
            $item = $kasus->items()->where('id', '>', (int) $sebelum)->first();
            $item?->update(['sumber' => $sumber]);

            return $item;
        });
    }

    public function hapusItem(KasusItem $item): void
    {
        DB::transaction(fn () => $this->kunciItemTerbuka($item)->delete());
    }

    /** Barang gudang yang kebutuhannya melebihi yang tersedia (pinjam_luar dan kasus yang sudah berangkat tidak ikut). */
    public function periksaKetersediaan(Kasus $kasus): array
    {
        if ($this->sudahBerangkat($kasus)) {
            return [];
        }

        $sisa = [];
        $hasil = [];
        foreach ($kasus->items()->get()->where('sumber', SumberItem::Gudang) as $i) {
            $aset = $i->adalahAset();
            $model = $aset ? Aset::withTrashed()->find($i->aset_id) : Bahan::find($i->bahan_id);
            if ($model === null) {
                continue;
            }
            $kunci = ($aset ? 'aset:' : 'bahan:').$model->id;
            $sisa[$kunci] ??= $aset ? $model->tersediaMinimum(today()) : $model->stokTersedia();
            $tersedia = max($sisa[$kunci], 0);
            if ($i->jumlah > $tersedia) {
                $hasil[] = ['item_id' => $i->id, 'nama' => $model->nama, 'jenis' => $aset ? 'aset' : 'bahan', 'butuh' => $i->jumlah, 'tersedia' => $tersedia];
            }
            $sisa[$kunci] -= $i->jumlah;
        }

        return $hasil;
    }

    /**
     * Dipanggil ubahStatus di dalam transaksinya (kasus sudah terkunci). Semua aset gudang dicek (dengan kunci baris aset)
     * sebelum ada yang ditulis; aset gudang dicatat di pemakaian_aset (widget ambulans membaca dari sini).
     */
    private function berangkat(Kasus $kasus): void
    {
        // Aturan snapshot (MySQL REPEATABLE READ): baca item dengan kunci, lalu kunci aset sebelum cek ketersediaan.
        $items = $kasus->items()->lockForUpdate()->get();
        $gudang = $items->filter(fn (KasusItem $i) => $i->adalahAset() && $i->sumber === SumberItem::Gudang);
        $aset = Aset::whereIn('id', $gudang->pluck('aset_id')->unique()->sort()->values())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $kurang = [];
        foreach ($gudang->groupBy('aset_id') as $id => $grup) {
            $a = $aset->get($id) ?? throw ValidationException::withMessages(['barang' => 'Salah satu aset kasus sudah tidak tersedia di data.']);
            $butuh = (int) $grup->sum('jumlah');
            $tersedia = max($a->tersediaMinimum(today()), 0);
            if ($butuh > $tersedia) {
                $kurang[] = "{$a->nama} (butuh {$butuh}, tersedia {$tersedia})";
            }
        }
        if ($kurang !== []) {
            throw ValidationException::withMessages([
                'barang' => 'Aset gudang tidak mencukupi: '.implode('; ', $kurang).'. Ubah sumber menjadi pinjam luar atau kurangi jumlahnya.',
            ]);
        }

        foreach ($gudang as $i) {
            $p = $this->pemakaian->catat($aset[$i->aset_id], $i->jumlah, $kasus->nomor, "Kasus {$kasus->nomor}", today());
            $i->update(['pemakaian_aset_id' => $p->id]);
        }
    }

    /**
     * Penilaian penutupan aset: rusak + hilang <= jumlah dibawa; kembali baik = jumlah - rusak - hilang (dihitung).
     * Gudang: menutup pemakaian; rusak menambah aset.jumlah_rusak (perbaikannya diajukan terpisah); hilang
     * mengurangi aset.jumlah (jumlah tidak pernah < 0, jumlah_rusak dijepit ke jumlah). Perubahan aset
     * tercatat di audit log Aset (berlabel kasus lewat auditTags).
     * pinjam_luar: hanya baik, aset tidak disentuh. Item bukan aset / kasus belum berangkat / sudah ditutup /
     * sudah dicatat -> LogicException.
     */
    public function catatPengembalianAset(KasusItem $i, int $rusak, int $hilang): KasusItem
    {
        return DB::transaction(function () use ($i, $rusak, $hilang) {
            $item = KasusItem::whereKey($i->id)->lockForUpdate()->firstOrFail();
            $kasus = $this->kasusPenutupan($item, true);
            if ($item->sudahDinilai()) {
                throw new LogicException('Pengembalian item ini sudah dicatat.');
            }
            if ($rusak < 0 || $hilang < 0) {
                throw ValidationException::withMessages(['jumlah_rusak' => 'Jumlah tidak boleh negatif.']);
            }
            if ($rusak + $hilang > $item->jumlah) {
                throw ValidationException::withMessages(['jumlah_rusak' => "Rusak + hilang tidak boleh melebihi jumlah dibawa ({$item->jumlah})."]);
            }

            if ($item->sumber === SumberItem::PinjamLuar) {
                if ($rusak > 0 || $hilang > 0) {
                    throw ValidationException::withMessages(['jumlah_rusak' => 'Aset pinjam luar hanya bisa dikembalikan dalam keadaan baik.']);
                }
            } else {
                $aset = Aset::withTrashed()->whereKey($item->aset_id)->lockForUpdate()->firstOrFail();
                if ($rusak > 0 && $aset->lacak_kondisi === false) {
                    throw ValidationException::withMessages(['jumlah_rusak' => "{$aset->nama} tidak dilacak kondisinya, jumlah rusak harus 0."]);
                }
                if ($item->jumlah > 0) {
                    $pemakaian = $item->pemakaian_aset_id !== null ? PemakaianAset::withTrashed()->find($item->pemakaian_aset_id) : null;
                    // Toleran: pemakaian yang sudah dikembalikan lewat jalur lain tidak boleh memblokir penutupan.
                    // Pemakaian terhapus-lunak (data lama, sebelum hapus diblokir) dilewati: kembalikan() tidak melihatnya.
                    if ($pemakaian !== null && ! $pemakaian->trashed() && $pemakaian->tanggal_kembali === null) {
                        $this->pemakaian->kembalikan($pemakaian, today());
                    }
                    if ($hilang > 0) {
                        $aset->jumlah = max($aset->jumlah - $hilang, 0);
                    }
                    if ($rusak > 0) {
                        $aset->jumlah_rusak += $rusak;
                    }
                    $aset->jumlah_rusak = min($aset->jumlah_rusak, $aset->jumlah);
                    $aset->auditTags = ["kasus:{$kasus->nomor}"];
                    $aset->save();
                }
            }

            $item->update(['jumlah_rusak' => $rusak, 'jumlah_hilang' => $hilang]);

            return $item;
        });
    }

    /** Penutupan bagian 1: bahan yang benar-benar terpakai (0..jumlah); hanya di sini stok berkurang. */
    public function catatBahanTerpakai(KasusItem $i, int $terpakai): KasusItem
    {
        return DB::transaction(function () use ($i, $terpakai) {
            $item = KasusItem::whereKey($i->id)->lockForUpdate()->firstOrFail();
            // Aturan snapshot (MySQL REPEATABLE READ): kunci baris bahan SEBELUM pembacaan biasa apa pun
            // (kasusPenutupan membaca kasus). Kalau tidak, snapshot terbentuk lebih dulu dan stok() di
            // StokService::catat dihitung dari snapshot lama -> mutasi keluar bersamaan bisa membuat stok negatif.
            if ($item->bahan_id !== null) {
                Bahan::whereKey($item->bahan_id)->lockForUpdate()->first();
            }
            $kasus = $this->kasusPenutupan($item, false);
            if ($item->jumlah_terpakai !== null) {
                throw new LogicException('Bahan terpakai item ini sudah dicatat.');
            }
            if ($terpakai < 0 || $terpakai > $item->jumlah) {
                throw ValidationException::withMessages(['jumlah_terpakai' => "Jumlah terpakai harus antara 0 dan {$item->jumlah}."]);
            }

            if ($terpakai > 0) {
                $bahan = Bahan::findOrFail($item->bahan_id);
                try {
                    $this->stok->catat($bahan, JenisMutasi::Keluar, $terpakai, today(), "Kasus {$kasus->nomor}", $kasus->id);
                } catch (ValidationException $e) {
                    if (! isset($e->errors()['jumlah'])) {
                        throw $e;
                    }
                    throw ValidationException::withMessages(['jumlah_terpakai' => "Stok sistem {$bahan->nama} hanya {$bahan->stok()}. Koreksi stok dulu di menu Bahan dengan mencatat mutasi Masuk berketerangan 'koreksi', lalu ulangi."]);
                }
            }
            $item->update(['jumlah_terpakai' => $terpakai]);

            return $item;
        });
    }

    /**
     * Tunggakan KK almarhum (juga untuk kasus keluarga): tagihan dengan sisa > 0 urut tahun, dan penanda
     * berpotensi hilang hak bila tagihan tahun T-1 dan T-2 (T = tahun meninggal) keduanya ada dan terbayar 0.
     *
     * @return array{tagihan: Collection, berpotensi_hilang_hak: bool}
     */
    public function tunggakan(Kasus $k): array
    {
        if ($k->bukanAnggota()) {
            return ['tagihan' => collect(), 'berpotensi_hilang_hak' => false];
        }

        // Hak layanan bergantung pada iuran seluruh KK: tampilkan tunggakan semua orang di KK almarhum.
        return $this->hitungTunggakan($k, Tagihan::denganTerbayar()->with('anggota')
            ->where('kartu_keluarga_id', $k->almarhum?->kartu_keluarga_id)->orderBy('tahun')->get());
    }

    /** Tagihan almarhum sendiri yang belum lunas (yang bisa diputihkan). */
    public function tunggakanAlmarhum(Kasus $k): Collection
    {
        return $k->bukanAnggota() ? collect()
            : Tagihan::denganTerbayar()->where('anggota_id', $k->almarhum_id)->orderBy('tahun')->get()->filter(fn (Tagihan $t) => $t->sisa() > 0)->values();
    }

    /** Pemutihan yang menunggu keputusan pimpinan untuk almarhum kasus ini, bila ada. */
    public function pemutihanMenunggu(Kasus $k): ?Persetujuan
    {
        return $k->bukanAnggota() ? null : Persetujuan::where('jenis', JenisPersetujuan::Pemutihan->value)
            ->where('status', StatusPersetujuan::Menunggu->value)
            ->where('subjek_type', (new Anggota)->getMorphClass())->where('subjek_id', $k->almarhum_id)->first();
    }

    /**
     * Ajukan pemutihan tunggakan almarhum (keputusan pengguna 2026-12-11): hanya almarhum anggota berstatus tidak mampu
     * yang masih menunggak; jumlah = total sisa saat diajukan; subjek = anggota almarhum. Diterapkan otomatis saat
     * pimpinan menyetujui (PersetujuanService::setujui).
     */
    public function ajukanPemutihan(Kasus $k, User $oleh): Persetujuan
    {
        return DB::transaction(function () use ($k, $oleh) {
            $k = Kasus::lockForUpdate()->findOrFail($k->id);
            if ($k->bukanAnggota()) {
                throw ValidationException::withMessages(['pemutihan' => 'Pemutihan hanya untuk almarhum anggota.']);
            }
            if ($k->status_ekonomi !== StatusEkonomi::TidakMampu) {
                throw ValidationException::withMessages(['pemutihan' => 'Pemutihan hanya untuk almarhum berstatus tidak mampu.']);
            }
            $sisa = (int) $this->tunggakanAlmarhum($k)->sum(fn (Tagihan $t) => $t->sisa());
            if ($sisa === 0) {
                throw ValidationException::withMessages(['pemutihan' => 'Almarhum tidak punya tunggakan.']);
            }
            if ($this->pemutihanMenunggu($k)) {
                throw ValidationException::withMessages(['pemutihan' => 'Pemutihan untuk almarhum ini sudah diajukan dan menunggu keputusan pimpinan.']);
            }

            return app(PersetujuanService::class)->ajukan(JenisPersetujuan::Pemutihan, $sisa,
                "Pemutihan tunggakan iuran almarhum {$k->nama_almarhum} (kasus {$k->nomor})", $oleh, $k->almarhum);
        });
    }

    /**
     * Penutupan bagian 2, seluruhnya dalam satu transaksi: prasyarat dicek dulu (semua yang belum terpenuhi
     * dilaporkan sekaligus dalam satu ValidationException), lalu almarhum dicatat meninggal, kepala KK pindah ke penerus
     * bila ada, dan kasus ditandai ditutup. Kegagalan di mana pun membatalkan semuanya.
     */
    public function tutup(Kasus $k, ?string $catatan = null, ?Anggota $penerus = null): Kasus
    {
        return DB::transaction(function () use ($k, $catatan, $penerus) {
            // Aturan snapshot (MySQL REPEATABLE READ): kunci kasus lebih dulu, lalu semua baris yang ikut
            // diputuskan (item, anggota satu KK) dengan pembacaan mengunci, baru pembacaan biasa.
            $kasus = Kasus::lockForUpdate()->findOrFail($k->id);
            $this->pastikanTerbuka($kasus);
            $items = $kasus->items()->lockForUpdate()->get();

            $anggota = null;
            $satuKk = collect();
            if (! $kasus->bukanAnggota()) {
                $anggota = Anggota::lockForUpdate()->findOrFail($kasus->almarhum_id);
                $satuKk = Anggota::where('kartu_keluarga_id', $anggota->kartu_keluarga_id)->whereKeyNot($anggota->id)
                    ->orderBy('id')->lockForUpdate()->get();
            }

            $galat = [];

            $berangkat = $this->sudahBerangkat($kasus);
            $asetBelum = $items->filter(fn ($i) => $berangkat && $i->adalahAset() && ! $i->sudahDinilai());
            if ($asetBelum->isNotEmpty()) {
                $nama = Aset::withTrashed()->whereIn('id', $asetBelum->pluck('aset_id'))->pluck('nama', 'id');
                $galat['item_aset'] = 'Pengembalian aset belum dicatat: '.$asetBelum->map(fn ($i) => $nama[$i->aset_id] ?? 'aset')->unique()->implode(', ').'.';
            }
            $bahanBelum = $items->filter(fn ($i) => $berangkat && ! $i->adalahAset() && ! $i->sudahDinilai());
            if ($bahanBelum->isNotEmpty()) {
                $nama = Bahan::whereIn('id', $bahanBelum->pluck('bahan_id'))->pluck('nama', 'id');
                $galat['item_bahan'] = 'Jumlah bahan terpakai belum dikonfirmasi: '.$bahanBelum->map(fn ($i) => $nama[$i->bahan_id] ?? 'bahan')->unique()->implode(', ').'.';
            }

            // Anggota KK yang hidup dan tidak punya kasus terbuka (R9): yang punya kasus terbuka tidak bisa jadi
            // penerus dan tidak memaksa penerus.
            $adaKasusTerbuka = Kasus::whereIn('almarhum_id', $satuKk->pluck('id'))
                ->where('status', '!=', StatusKasus::Ditutup->value)
                ->whereKeyNot($kasus->id)
                ->pluck('almarhum_id')->all();
            $hidup = $satuKk->filter(fn (Anggota $a) => ! $a->meninggal() && ! in_array($a->id, $adaKasusTerbuka, true));
            $butuhPenerus = (bool) $anggota?->isKepala() && $hidup->isNotEmpty();
            $barisPenerus = null;
            if ($butuhPenerus && $penerus === null) {
                $galat['penerus'] = 'Almarhum adalah kepala KK dan keluarganya masih ada. Pilih penerus KK.';
            } elseif ($butuhPenerus) {
                $barisPenerus = $hidup->firstWhere('id', $penerus->id);
                if ($barisPenerus === null) {
                    $galat['penerus'] = 'Penerus harus anggota keluarga almarhum yang masih hidup dan tidak sedang punya kasus terbuka.';
                }
            } elseif ($penerus !== null) {
                $galat['penerus'] = 'Penerus KK hanya dipilih untuk almarhum kepala KK yang masih punya keluarga hidup.';
            }

            if ($galat !== []) {
                throw ValidationException::withMessages($galat);
            }

            if ($anggota !== null) {
                $anggota->tanggal_meninggal = $kasus->tanggal_meninggal;
                $anggota->save();
            }

            // Tunggakan almarhum tetap tagihan KK (ditagihkan ke kepala, baru bila ada penerus); pemutihan lewat persetujuan.
            if ($barisPenerus !== null) {
                $this->jadikanKepala($anggota, $barisPenerus);
            }

            $kasus->status = StatusKasus::Ditutup;
            $kasus->save();
            $kasus->statusLog()->create(['status' => StatusKasus::Ditutup, 'waktu' => now(), 'user_id' => Auth::id(), 'catatan' => $catatan]);

            return $kasus;
        });
    }

    /**
     * Pewarisan KK = kepala_id pindah ke penerus. Dipanggil di dalam transaksi tutup, setelah semua baris terkunci.
     * Alamat dan status ekonomi kepala lama disalin ke kolom penerus yang kosong, agar tanggungan lain tetap
     * "ikut kepala" dengan nilai yang sama.
     */
    private function jadikanKepala(Anggota $lama, Anggota $penerus): void
    {
        foreach (['alamat', 'kawasan', 'rw', 'rt'] as $kolom) {
            $penerus->{$kolom} ??= $lama->{$kolom};
        }
        $penerus->status_ekonomi = $lama->status_ekonomi;
        $penerus->hubungan = 'kepala';
        $penerus->save();

        $lama->kartuKeluarga()->update(['kepala_id' => $penerus->id]);
    }

    /** @return array{tagihan: Collection, berpotensi_hilang_hak: bool} */
    private function hitungTunggakan(Kasus $k, Collection $semua): array
    {
        $berpotensi = TunggakanService::berpotensiHilangHak($semua, $k->tanggal_meninggal->year);

        return ['tagihan' => $semua->filter(fn (Tagihan $t) => $t->sisa() > 0)->values(), 'berpotensi_hilang_hak' => $berpotensi];
    }

    /** Dipanggil setelah kunci item: kasus harus terbuka dan sudah berangkat, item harus berjenis $jenis (LogicException). */
    private function kasusPenutupan(KasusItem $item, bool $aset): Kasus
    {
        $kasus = Kasus::findOrFail($item->kasus_id);
        $this->pastikanTerbuka($kasus);
        if (! $this->sudahBerangkat($kasus)) {
            throw new LogicException('Kasus belum berangkat.');
        }
        if ($item->adalahAset() !== $aset) {
            throw new LogicException('Item ini bukan item '.($aset ? 'aset' : 'bahan').'.');
        }

        return $kasus;
    }

    private function pastikanTerbuka(Kasus $kasus): void
    {
        if ($kasus->status === StatusKasus::Ditutup) {
            throw new LogicException('Kasus yang sudah ditutup tidak bisa diubah.');
        }
    }

    /** Berangkat = kasus sudah di status Pengiriman atau sesudahnya. */
    public function sudahBerangkat(Kasus $kasus): bool
    {
        return $kasus->status->urutan() >= StatusKasus::Pengiriman->urutan();
    }

    private function kunciItemTerbuka(KasusItem $item): KasusItem
    {
        $kasus = Kasus::lockForUpdate()->findOrFail($item->kasus_id);
        $this->pastikanTerbuka($kasus);
        $item = KasusItem::findOrFail($item->id);
        if ($this->sudahBerangkat($kasus)) {
            throw new LogicException('Barang tidak bisa diubah setelah berangkat.');
        }

        return $item;
    }

    private function validasiDasar(array $data): void
    {
        if (MakamJenis::tryFrom($data['makam_jenis'] ?? '') === null) {
            throw ValidationException::withMessages(['makam_jenis' => 'Jenis makam wajib dipilih.']);
        }
        if (blank($data['jenis_kelamin'] ?? null)) {
            throw ValidationException::withMessages(['jenis_kelamin' => 'Jenis kelamin wajib diisi.']);
        }
        if (blank($data['tanggal_meninggal'] ?? null)) {
            throw ValidationException::withMessages(['tanggal_meninggal' => 'Tanggal meninggal wajib diisi.']);
        }
        if (Carbon::parse($data['tanggal_meninggal'])->isFuture()) {
            throw ValidationException::withMessages(['tanggal_meninggal' => 'Tanggal meninggal tidak boleh di masa depan.']);
        }
    }

    private function nominalUangDuka(string $makamJenis): int
    {
        return Pengaturan::nilai(MakamJenis::from($makamJenis) === MakamJenis::TpuRekanan ? 'uang_duka_tpu_rekanan' : 'uang_duka_luar_tpu');
    }

    /** Dipanggil di dalam transaksi; kunci baris tahun itu (termasuk yang dihapus) agar nomor tidak ganda atau dipakai ulang. */
    private function nomorBerikut(int $tahun): string
    {
        $nomor = Kasus::withTrashed()->where('nomor', 'like', "KS-{$tahun}-%")->lockForUpdate()->pluck('nomor');
        $maks = $nomor->map(fn ($n) => (int) substr($n, strrpos($n, '-') + 1))->max() ?? 0;

        return sprintf('KS-%d-%03d', $tahun, $maks + 1);
    }
}
