<?php

namespace App\Services;

use App\Enums\JenisAlmarhum;
use App\Enums\JenisKelamin;
use App\Enums\JenisMutasi;
use App\Enums\KeputusanTunggakan;
use App\Enums\LokasiPemandian;
use App\Enums\MakamJenis;
use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Enums\StatusKeluarga;
use App\Enums\StatusPerbaikan;
use App\Enums\SumberItem;
use App\Enums\TahapItem;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\Keluarga;
use App\Models\PaketItem;
use App\Models\PemakaianAset;
use App\Models\Pengaturan;
use App\Models\Perbaikan;
use App\Models\Tagihan;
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
        unset($data['nomor'], $data['status'], $data['status_ekonomi'], $data['uang_duka_nominal'], $data['biaya_non_anggota_nominal']);

        $jenis = JenisAlmarhum::tryFrom($data['jenis_almarhum'] ?? '')
            ?? throw ValidationException::withMessages(['jenis_almarhum' => 'Jenis almarhum tidak valid.']);
        $data['tanggal_lapor'] = Carbon::parse($data['tanggal_lapor'] ?? today())->toDateString();

        $this->validasiDasar($data);

        return DB::transaction(function () use ($data, $jenis) {
            $anggota = null;
            if ($jenis !== JenisAlmarhum::BukanAnggota) {
                $anggota = Anggota::lockForUpdate()->find($data['anggota_id'] ?? null)
                    ?? throw ValidationException::withMessages(['anggota_id' => 'Anggota wajib dipilih.']);
                if ($anggota->status === StatusAnggota::Meninggal) {
                    throw ValidationException::withMessages(['anggota_id' => 'Anggota ini sudah tercatat meninggal.']);
                }
            }

            if ($jenis === JenisAlmarhum::AnggotaUtama) {
                $data['keluarga_id'] = null;
                $data['nama_almarhum'] = filled($data['nama_almarhum'] ?? null) ? $data['nama_almarhum'] : $anggota->nama;
                $data['wilayah_id'] = $anggota->wilayah_id;
                $duplikat = Kasus::where('jenis_almarhum', JenisAlmarhum::AnggotaUtama->value)->where('anggota_id', $anggota->id);
                $kolom = 'anggota_id';
            } elseif ($jenis === JenisAlmarhum::Keluarga) {
                $keluarga = Keluarga::lockForUpdate()->find($data['keluarga_id'] ?? null)
                    ?? throw ValidationException::withMessages(['keluarga_id' => 'Anggota keluarga wajib dipilih.']);
                if ($keluarga->anggota_id !== $anggota->id) {
                    throw ValidationException::withMessages(['keluarga_id' => 'Anggota keluarga ini bukan milik anggota yang dipilih.']);
                }
                if ($keluarga->status === StatusKeluarga::Meninggal) {
                    throw ValidationException::withMessages(['keluarga_id' => 'Anggota keluarga ini sudah tercatat meninggal.']);
                }
                $data['nama_almarhum'] = filled($data['nama_almarhum'] ?? null) ? $data['nama_almarhum'] : $keluarga->nama;
                $data['wilayah_id'] = $anggota->wilayah_id;
                $duplikat = Kasus::where('keluarga_id', $keluarga->id);
                $kolom = 'keluarga_id';
            } else {
                $data['anggota_id'] = null;
                $data['keluarga_id'] = null;
            }

            if (isset($duplikat) && ($ada = $duplikat->first())) {
                throw ValidationException::withMessages([$kolom => "Almarhum ini sudah punya kasus {$ada->nomor}."]);
            }

            $data['nomor'] = $this->nomorBerikut((int) substr($data['tanggal_lapor'], 0, 4));
            $data['status'] = StatusKasus::Dilaporkan;
            $data['status_ekonomi'] = $anggota?->status_ekonomi ?? StatusEkonomi::Biasa;
            $data['uang_duka_nominal'] = $jenis === JenisAlmarhum::BukanAnggota ? 0 : $this->nominalUangDuka($data['makam_jenis']);
            $data['biaya_non_anggota_nominal'] = $jenis === JenisAlmarhum::BukanAnggota ? Pengaturan::nilai('biaya_non_anggota') : 0;

            $kasus = Kasus::create($data);
            $kasus->statusLog()->create(['status' => StatusKasus::Dilaporkan, 'waktu' => now(), 'user_id' => Auth::id()]);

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
                $data['jenis_almarhum'], $data['anggota_id'], $data['keluarga_id']);

            if (array_key_exists('jenis_kelamin', $data) && blank($data['jenis_kelamin'])) {
                throw ValidationException::withMessages(['jenis_kelamin' => 'Jenis kelamin wajib diisi.']);
            }
            if (isset($data['tanggal_meninggal']) && Carbon::parse($data['tanggal_meninggal'])->isFuture()) {
                throw ValidationException::withMessages(['tanggal_meninggal' => 'Tanggal meninggal tidak boleh di masa depan.']);
            }

            $kasus->fill($data);
            if ($kasus->isDirty('makam_jenis') && $kasus->jenis_almarhum !== JenisAlmarhum::BukanAnggota && ! $kasus->uangDukaDibayar()) {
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

            $kasus->status = $baru;
            if ($baru === StatusKasus::Dimakamkan && $kasus->waktu_dimakamkan === null) {
                $kasus->waktu_dimakamkan = now();
            }
            $kasus->save();
            $kasus->statusLog()->create(['status' => $baru, 'waktu' => now(), 'user_id' => Auth::id(), 'catatan' => $catatan]);

            return $kasus;
        });
    }

    /** Membuat kasus_item dari paket_item aktif sesuai tahap yang berlaku; mengembalikan jumlah item. */
    public function siapkanPaket(Kasus $kasus): int
    {
        return DB::transaction(function () use ($kasus) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);
            $this->pastikanTerbuka($kasus);
            if ($kasus->items()->exists()) {
                throw new LogicException('Kasus ini sudah punya paket.');
            }

            $tahap = [TahapItem::Pengantaran->value];
            if ($kasus->pb_memandikan) {
                $tahap[] = TahapItem::Memandikan->value;
            }
            if ($kasus->pb_mengkafani) {
                $tahap[] = TahapItem::Mengkafani->value;
            }
            if ($kasus->lokasi_pemandian === LokasiPemandian::RumahDuka) {
                $tahap[] = TahapItem::PersiapanArea->value;
            }
            if ($kasus->butuh_tandu) {
                $tahap[] = TahapItem::Evakuasi->value;
            }

            $n = 0;
            foreach (PaketItem::where('aktif', true)->whereIn('tahap', $tahap)->orderBy('id')->get() as $p) {
                $rencana = match ($kasus->jenis_kelamin) {
                    JenisKelamin::L => $p->jumlah_laki ?? $p->jumlah,
                    JenisKelamin::P => $p->jumlah_perempuan ?? $p->jumlah,
                    default => $p->jumlah,
                };
                $kasus->items()->create([
                    'jenis' => $p->jenis,
                    'aset_id' => $p->aset_id,
                    'bahan_id' => $p->bahan_id,
                    'tahap' => $p->tahap,
                    'sumber' => SumberItem::Gudang,
                    'jumlah_rencana' => (int) $rencana,
                ]);
                $n++;
            }

            return $n;
        });
    }

    public function ubahItem(KasusItem $item, array $data): KasusItem
    {
        return DB::transaction(function () use ($item, $data) {
            $item = $this->kunciItemTerbuka($item);

            if (array_key_exists('jumlah_rencana', $data)) {
                if (filter_var($data['jumlah_rencana'], FILTER_VALIDATE_INT) === false || (int) $data['jumlah_rencana'] < 0) {
                    throw ValidationException::withMessages(['jumlah_rencana' => 'Jumlah rencana tidak boleh negatif.']);
                }
                $item->jumlah_rencana = (int) $data['jumlah_rencana'];
            }
            if (array_key_exists('sumber', $data)) {
                $item->sumber = SumberItem::tryFrom($data['sumber'] instanceof SumberItem ? $data['sumber']->value : (string) $data['sumber'])
                    ?? throw ValidationException::withMessages(['sumber' => 'Sumber tidak valid.']);
            }
            $item->save();

            return $item;
        });
    }

    public function hapusItem(KasusItem $item): void
    {
        DB::transaction(fn () => $this->kunciItemTerbuka($item)->delete());
    }

    /** Item yang kebutuhannya melebihi yang tersedia (item pinjam_luar dan kasus yang sudah berangkat tidak ikut). */
    public function periksaKetersediaan(Kasus $kasus): array
    {
        $items = $kasus->items()->get();
        if ($this->adaDibawa($items)) {
            return [];
        }

        $sisa = [];
        $hasil = [];
        foreach ($items->where('sumber', SumberItem::Gudang) as $i) {
            $aset = $i->jenis === 'aset';
            $model = $aset ? Aset::withTrashed()->find($i->aset_id) : Bahan::find($i->bahan_id);
            if ($model === null) {
                continue;
            }
            $kunci = $i->jenis.':'.$model->id;
            $sisa[$kunci] ??= $aset ? $model->tersediaMinimum(today()) : $model->stokTersedia();
            $tersedia = max($sisa[$kunci], 0);
            if ($i->jumlah_rencana > $tersedia) {
                $hasil[] = ['item_id' => $i->id, 'nama' => $model->nama, 'jenis' => $i->jenis, 'butuh' => $i->jumlah_rencana, 'tersedia' => $tersedia];
            }
            $sisa[$kunci] -= $i->jumlah_rencana;
        }

        return $hasil;
    }

    /**
     * Atomik: semua aset gudang dicek (dengan kunci baris aset) sebelum ada yang ditulis.
     * "Sudah berangkat" = ada item dengan jumlah_dibawa > 0 (kolom itu default 0, bukan null).
     */
    public function berangkat(Kasus $kasus): void
    {
        DB::transaction(function () use ($kasus) {
            $kasus = Kasus::lockForUpdate()->findOrFail($kasus->id);
            $this->pastikanTerbuka($kasus);
            // Aturan snapshot (MySQL REPEATABLE READ): semua pembacaan sebelum kunci aset harus pembacaan
            // mengunci (lockForUpdate), sebab pembacaan biasa membuka snapshot transaksi dan membuat
            // pengecekan ketersediaan di bawah membaca pemakaian_aset yang basi. Muat data lain (nama dsb.)
            // hanya SETELAH kunci aset diambil.
            $items = $kasus->items()->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['paket' => 'Siapkan paket dulu sebelum berangkat.']);
            }
            if ($this->adaDibawa($items)) {
                throw new LogicException('Kasus ini sudah berangkat.');
            }
            if ($items->sum('jumlah_rencana') < 1) {
                throw ValidationException::withMessages(['paket' => 'Isi jumlah rencana minimal satu item sebelum berangkat.']);
            }

            $gudang = $items->filter(fn ($i) => $i->jenis === 'aset' && $i->sumber === SumberItem::Gudang && $i->jumlah_rencana > 0);
            $asetIds = $gudang->pluck('aset_id')->unique()->sort()->values();
            $aset = Aset::whereIn('id', $asetIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $kurang = [];
            foreach ($gudang->groupBy('aset_id') as $id => $grup) {
                $a = $aset->get($id) ?? throw ValidationException::withMessages(['paket' => 'Salah satu aset pada paket sudah tidak tersedia di data.']);
                $butuh = (int) $grup->sum('jumlah_rencana');
                $tersedia = max($a->tersediaMinimum(today()), 0);
                if ($butuh > $tersedia) {
                    $kurang[] = "{$a->nama} (butuh {$butuh}, tersedia {$tersedia})";
                }
            }
            if ($kurang !== []) {
                throw ValidationException::withMessages([
                    'paket' => 'Aset gudang tidak mencukupi: '.implode('; ', $kurang).'. Ubah sumber menjadi pinjam_luar atau kurangi jumlahnya.',
                ]);
            }

            foreach ($items as $i) {
                if ($gudang->contains('id', $i->id)) {
                    $p = $this->pemakaian->catat($aset[$i->aset_id], $i->jumlah_rencana, $kasus->nomor, "Kasus {$kasus->nomor}", today(), null, $kasus->id);
                    $i->pemakaian_aset_id = $p->id;
                }
                $i->jumlah_dibawa = $i->jumlah_rencana;
                $i->save();
            }
        });
    }

    /**
     * Penutupan bagian 1: hasil kembali item aset. baik + rusak + hilang harus sama dengan jumlah_dibawa.
     * Gudang: menutup pemakaian; rusak menambah aset.jumlah_rusak + satu Perbaikan direncanakan; hilang
     * mengurangi aset.jumlah (jumlah tidak pernah < 0, jumlah_rusak dijepit ke jumlah). Perubahan aset
     * tercatat di audit log Aset (tanpa keterangan kasus; kasus terhubung lewat Perbaikan dan pemakaian_aset).
     * pinjam_luar: hanya baik, aset tidak disentuh. Item bukan aset / kasus belum berangkat / sudah ditutup /
     * sudah dicatat -> LogicException.
     */
    public function catatPengembalianAset(KasusItem $i, int $baik, int $rusak, int $hilang): KasusItem
    {
        return DB::transaction(function () use ($i, $baik, $rusak, $hilang) {
            $item = KasusItem::whereKey($i->id)->lockForUpdate()->firstOrFail();
            $kasus = $this->kasusPenutupan($item, 'aset');
            if ($item->jumlah_baik !== null) {
                throw new LogicException('Pengembalian item ini sudah dicatat.');
            }
            if ($baik < 0 || $rusak < 0 || $hilang < 0) {
                throw ValidationException::withMessages(['jumlah_baik' => 'Jumlah tidak boleh negatif.']);
            }
            if ($baik + $rusak + $hilang !== $item->jumlah_dibawa) {
                throw ValidationException::withMessages(['jumlah_baik' => "Baik + rusak + hilang harus sama dengan jumlah dibawa ({$item->jumlah_dibawa})."]);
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
                if ($item->jumlah_dibawa > 0) {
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
                    if ($rusak > 0) {
                        Perbaikan::create([
                            'aset_id' => $aset->id,
                            'tanggal' => today()->toDateString(),
                            'uraian' => "Rusak saat kasus {$kasus->nomor}",
                            'jumlah_unit' => $rusak,
                            'biaya' => 0,
                            'status' => StatusPerbaikan::Direncanakan,
                        ]);
                    }
                }
            }

            $item->update(['jumlah_baik' => $baik, 'jumlah_rusak' => $rusak, 'jumlah_hilang' => $hilang]);

            return $item;
        });
    }

    /** Penutupan bagian 1: bahan yang benar-benar terpakai (0..jumlah_dibawa); hanya di sini stok berkurang. */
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
            $kasus = $this->kasusPenutupan($item, 'bahan');
            if ($item->jumlah_terpakai !== null) {
                throw new LogicException('Bahan terpakai item ini sudah dicatat.');
            }
            if ($terpakai < 0 || $terpakai > $item->jumlah_dibawa) {
                throw ValidationException::withMessages(['jumlah_terpakai' => "Jumlah terpakai harus antara 0 dan {$item->jumlah_dibawa}."]);
            }

            if ($terpakai > 0) {
                $bahan = Bahan::findOrFail($item->bahan_id);
                try {
                    $this->stok->catat($bahan, JenisMutasi::Keluar, $terpakai, today(), "Kasus {$kasus->nomor}", null, null, false, $kasus->id);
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
        if ($k->jenis_almarhum === JenisAlmarhum::BukanAnggota || $k->anggota_id === null) {
            return ['tagihan' => collect(), 'berpotensi_hilang_hak' => false];
        }

        return $this->hitungTunggakan($k, Tagihan::where('anggota_id', $k->anggota_id)->orderBy('tahun')->get());
    }

    /**
     * Penutupan bagian 2, seluruhnya dalam satu transaksi: prasyarat dicek dulu (semua yang belum terpenuhi
     * dilaporkan sekaligus dalam satu ValidationException), lalu anggota/keluarga ditutup, penerus KK dibuat
     * bila ada, dan kasus ditandai ditutup. Kegagalan di mana pun membatalkan semuanya.
     */
    public function tutup(Kasus $k, KeputusanTunggakan $keputusan, ?string $catatan = null, ?Keluarga $penerus = null): Kasus
    {
        return DB::transaction(function () use ($k, $keputusan, $catatan, $penerus) {
            // Aturan snapshot (MySQL REPEATABLE READ): kunci kasus lebih dulu, lalu semua baris yang ikut
            // diputuskan (item, anggota, keluarga, tagihan) dengan pembacaan mengunci, baru pembacaan biasa.
            $kasus = Kasus::lockForUpdate()->findOrFail($k->id);
            $this->pastikanTerbuka($kasus);
            $items = $kasus->items()->lockForUpdate()->get();

            $anggota = null;
            $keluarga = collect();
            $tagihan = collect();
            if ($kasus->jenis_almarhum !== JenisAlmarhum::BukanAnggota && $kasus->anggota_id !== null) {
                $anggota = Anggota::lockForUpdate()->findOrFail($kasus->anggota_id);
                $keluarga = Keluarga::withTrashed()->where('anggota_id', $anggota->id)->orderBy('id')->lockForUpdate()->get();
                $tagihan = Tagihan::where('anggota_id', $anggota->id)->orderBy('tahun')->lockForUpdate()->get();
            }
            // Baris keluarga almarhum dikunci langsung lewat keluarga_id: bisa saja sudah tidak di KK ini.
            $kelAlmarhum = $kasus->jenis_almarhum === JenisAlmarhum::Keluarga && $kasus->keluarga_id !== null
                ? Keluarga::withTrashed()->lockForUpdate()->find($kasus->keluarga_id)
                : null;

            $galat = [];

            $asetBelum = $items->filter(fn ($i) => $i->jenis === 'aset' && $i->jumlah_dibawa > 0 && $i->jumlah_baik === null);
            if ($asetBelum->isNotEmpty()) {
                $nama = Aset::withTrashed()->whereIn('id', $asetBelum->pluck('aset_id'))->pluck('nama', 'id');
                $galat['item_aset'] = 'Pengembalian aset belum dicatat: '.$asetBelum->map(fn ($i) => $nama[$i->aset_id] ?? 'aset')->unique()->implode(', ').'.';
            }
            $bahanBelum = $items->filter(fn ($i) => $i->jenis === 'bahan' && $i->jumlah_dibawa > 0 && $i->jumlah_terpakai === null);
            if ($bahanBelum->isNotEmpty()) {
                $nama = Bahan::whereIn('id', $bahanBelum->pluck('bahan_id'))->pluck('nama', 'id');
                $galat['item_bahan'] = 'Jumlah bahan terpakai belum dikonfirmasi: '.$bahanBelum->map(fn ($i) => $nama[$i->bahan_id] ?? 'bahan')->unique()->implode(', ').'.';
            }

            // Keluarga hidup = tidak terhapus, status bukan meninggal, dan tidak punya kasus terbuka (R9): baris
            // dengan kasus terbuka tidak bisa jadi penerus, tidak memaksa penerus, dan tidak dipindah ke KK baru.
            $adaKasusTerbuka = Kasus::whereIn('keluarga_id', $keluarga->pluck('id'))
                ->where('status', '!=', StatusKasus::Ditutup->value)
                ->whereKeyNot($kasus->id)
                ->pluck('keluarga_id')->all();
            $hidup = $keluarga->filter(fn (Keluarga $kel) => ! $kel->trashed() && $kel->status !== StatusKeluarga::Meninggal
                && ! in_array($kel->id, $adaKasusTerbuka, true));
            $butuhPenerus = $kasus->jenis_almarhum === JenisAlmarhum::AnggotaUtama && $hidup->isNotEmpty();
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

            $belumLunas = $this->hitungTunggakan($kasus, $tagihan)['tagihan'];
            $opsi = $this->opsiKeputusan($kasus, $belumLunas->isNotEmpty(), $butuhPenerus);
            if (! in_array($keputusan, $opsi, true)) {
                $pilihan = implode(' atau ', array_map(fn (KeputusanTunggakan $o) => '"'.$o->label().'"', $opsi));
                $galat['keputusan_tunggakan'] = match (true) {
                    $keputusan === KeputusanTunggakan::Diputihkan && $kasus->status_ekonomi !== StatusEkonomi::TidakMampu => "Pemutihan hanya untuk almarhum berstatus tidak mampu. Pilih {$pilihan}.",
                    $keputusan === KeputusanTunggakan::TidakAda => "Almarhum masih punya tunggakan; pilih {$pilihan}.",
                    default => "Keputusan tunggakan \"{$keputusan->label()}\" tidak berlaku untuk kasus ini; pilih {$pilihan}.",
                };
            } elseif ($keputusan === KeputusanTunggakan::DicatatManual && trim((string) $catatan) === '') {
                $galat['catatan_tunggakan'] = 'Tunggakan masih tercatat belum lunas. Tulis di catatan bagaimana tunggakan ini akan diselesaikan.';
            }

            if ($galat !== []) {
                throw ValidationException::withMessages($galat);
            }

            if ($kasus->jenis_almarhum === JenisAlmarhum::AnggotaUtama) {
                $anggota->status = StatusAnggota::Meninggal;
                $anggota->tanggal_meninggal = $kasus->tanggal_meninggal;
                $anggota->save();

                $baru = $barisPenerus !== null ? $this->buatPenerus($kasus, $anggota, $barisPenerus, $hidup) : null;

                // Tagihan belum lunas (semua tahun) pindah ke penerus beserta pembayarannya; yang lunas tetap riwayat.
                if ($keputusan === KeputusanTunggakan::DibebankanPenerus) {
                    foreach ($belumLunas as $t) {
                        $t->anggota_id = $baru->id;
                        $t->save();
                    }
                }
                // Pemutihan: tagihan dianggap lunas tanpa uang masuk, tetap pada anggota lama (penerus mulai bersih).
                if ($keputusan === KeputusanTunggakan::Diputihkan) {
                    foreach ($belumLunas as $t) {
                        $t->diputihkan_pada = now();
                        $t->diputihkan_kasus_id = $kasus->id;
                        $t->save();
                    }
                }
            } elseif ($kasus->jenis_almarhum === JenisAlmarhum::Keluarga) {
                $kel = $kelAlmarhum
                    ?? throw ValidationException::withMessages(['keluarga_id' => 'Data keluarga almarhum tidak ditemukan.']);
                $kel->status = StatusKeluarga::Meninggal;
                $kel->tanggal_meninggal = $kasus->tanggal_meninggal;
                $kel->save();
            }

            $kasus->status = StatusKasus::Ditutup;
            $kasus->ditutup_pada = now();
            $kasus->keputusan_tunggakan = $keputusan;
            $kasus->catatan_tunggakan = $catatan;
            $kasus->save();
            $kasus->statusLog()->create(['status' => StatusKasus::Ditutup, 'waktu' => now(), 'user_id' => Auth::id(), 'catatan' => $catatan]);

            return $kasus;
        });
    }

    /** Dipanggil di dalam transaksi tutup, setelah semua baris terkunci. */
    private function buatPenerus(Kasus $kasus, Anggota $lama, Keluarga $penerus, Collection $hidup): Anggota
    {
        $baru = Anggota::create([
            'nama' => $penerus->nama,
            'wilayah_id' => $lama->wilayah_id,
            'status' => StatusAnggota::Aktif,
            'tahun_gabung' => $lama->tahun_gabung,
            'status_ekonomi' => $lama->status_ekonomi,
            'status_ekonomi_oleh' => $lama->status_ekonomi_oleh,
            'status_ekonomi_tanggal' => $lama->status_ekonomi_tanggal,
            'pewaris_dari_id' => $lama->id,
            // nama_normal dibiarkan NULL seperti anggota buatan form (kolom itu kunci impor).
            'catatan' => "Penerus KK dari {$lama->nama} (kasus {$kasus->nomor}).",
        ]);

        foreach ($hidup as $kel) {
            if ($kel->id === $penerus->id) {
                continue;
            }
            $kel->anggota_id = $baru->id;
            $kel->save();
        }
        $penerus->delete();

        return $baru;
    }

    /**
     * Keputusan tunggakan yang boleh dipilih saat penutupan. Kasus keluarga dan bukan anggota: tidak perlu keputusan
     * (tunggakan kasus keluarga milik KK yang masih hidup). Kepala KK menunggak: dibebankan ke penerus bila ada keluarga
     * hidup, selain itu tetap tercatat (diselesaikan manual); pemutihan hanya bila kasus berstatus tidak mampu.
     *
     * @return list<KeputusanTunggakan>
     */
    public function opsiKeputusan(Kasus $k, bool $adaTunggakan, bool $butuhPenerus): array
    {
        if ($k->jenis_almarhum !== JenisAlmarhum::AnggotaUtama || ! $adaTunggakan) {
            return [KeputusanTunggakan::TidakAda];
        }
        $opsi = [$butuhPenerus ? KeputusanTunggakan::DibebankanPenerus : KeputusanTunggakan::DicatatManual];
        if ($k->status_ekonomi === StatusEkonomi::TidakMampu) {
            $opsi[] = KeputusanTunggakan::Diputihkan;
        }

        return $opsi;
    }

    /** @return array{tagihan: Collection, berpotensi_hilang_hak: bool} */
    private function hitungTunggakan(Kasus $k, Collection $semua): array
    {
        $berpotensi = TunggakanService::berpotensiHilangHak($semua, $k->tanggal_meninggal->year);

        return ['tagihan' => $semua->filter(fn (Tagihan $t) => $t->sisa() > 0)->values(), 'berpotensi_hilang_hak' => $berpotensi];
    }

    /** Dipanggil setelah kunci item: kasus harus terbuka dan sudah berangkat, item harus berjenis $jenis (LogicException). */
    private function kasusPenutupan(KasusItem $item, string $jenis): Kasus
    {
        $kasus = Kasus::findOrFail($item->kasus_id);
        $this->pastikanTerbuka($kasus);
        if (! $this->sudahBerangkat($kasus)) {
            throw new LogicException('Kasus belum berangkat.');
        }
        if ($item->jenis !== $jenis) {
            throw new LogicException("Item ini bukan item {$jenis}.");
        }

        return $kasus;
    }

    private function pastikanTerbuka(Kasus $kasus): void
    {
        if ($kasus->status === StatusKasus::Ditutup) {
            throw new LogicException('Kasus yang sudah ditutup tidak bisa diubah.');
        }
    }

    /** Penanda berangkat: ada item dengan jumlah_dibawa > 0 (berangkat menolak kasus yang total rencananya 0). */
    public function sudahBerangkat(Kasus $kasus): bool
    {
        return $kasus->items()->where('jumlah_dibawa', '>', 0)->exists();
    }

    private function adaDibawa(Collection $items): bool
    {
        return $items->contains(fn ($i) => $i->jumlah_dibawa > 0);
    }

    private function kunciItemTerbuka(KasusItem $item): KasusItem
    {
        $kasus = Kasus::lockForUpdate()->findOrFail($item->kasus_id);
        $this->pastikanTerbuka($kasus);
        $item = KasusItem::findOrFail($item->id);
        if ($this->sudahBerangkat($kasus)) {
            throw new LogicException('Paket tidak bisa diubah setelah berangkat.');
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
