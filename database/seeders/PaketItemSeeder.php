<?php

namespace Database\Seeders;

use App\Enums\TahapItem;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\PaketItem;
use Illuminate\Database\Seeder;

class PaketItemSeeder extends Seeder
{
    /** tahap => [aset nama => jumlah], [bahan nama => jumlah] */
    private function paket(): array
    {
        return [
            [TahapItem::PersiapanArea, ['Tenda PB' => 1, 'Kursi' => 50, 'Hordeng' => 2, 'Gerobak angkut alat-alat' => 1, 'Kontainer' => 1], ['Perlak' => 0, 'Alas memandikan' => 0]],
            [TahapItem::Memandikan, ['Peralatan mandi jenazah' => 1, 'Ember besar' => 1, 'Ember kecil' => 1, 'Gayung' => 1, 'Celemek' => 10],
                ['Sabun' => 0, 'Dettol' => 0, 'Sarung tangan' => 0, 'Masker' => 0, 'Handuk' => 0, 'Kapas' => 0, 'Cotton bud' => 0, 'Ember' => 0, 'Gayung' => 0]],
            [TahapItem::Mengkafani, ['Tas peralatan' => 1], ['Kain kafan' => 0, 'Gunting' => 0, 'Kamper' => 0]],
            [TahapItem::Evakuasi, ['Tandu' => 1], []],
            [TahapItem::Pengantaran, ['Keranda' => 1], []],
        ];
    }

    public function run(): void
    {
        foreach ($this->paket() as [$tahap, $asets, $bahans]) {
            foreach ($asets as $nama => $jumlah) {
                if ($aset = Aset::where('nama', $nama)->first()) {
                    PaketItem::firstOrCreate(['jenis' => 'aset', 'aset_id' => $aset->id, 'tahap' => $tahap], ['jumlah' => $jumlah, 'aktif' => true]);
                } else {
                    $this->command?->warn("Aset \"{$nama}\" tidak ditemukan; dilewati dari paket {$tahap->value}.");
                }
            }
            foreach ($bahans as $nama => $jumlah) {
                if ($bahan = Bahan::where('nama', $nama)->first()) {
                    PaketItem::firstOrCreate(['jenis' => 'bahan', 'bahan_id' => $bahan->id, 'tahap' => $tahap], ['jumlah' => $jumlah, 'aktif' => true]);
                } else {
                    $this->command?->warn("Bahan \"{$nama}\" tidak ditemukan; dilewati dari paket {$tahap->value}.");
                }
            }
        }
    }
}
