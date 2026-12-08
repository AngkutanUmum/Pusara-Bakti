<?php

namespace App\Import;

use Carbon\CarbonImmutable;

/**
 * Hasil Periksa berkas impor iuran.
 *
 * @phpstan-type Baris array{baris:int, anggota_id:?int, tahun:int, tanggal:CarbonImmutable, pecahan:array{iuran:int,infaq_yayasan:int,infaq_pb:int}, tahap:?int, akun:\App\Enums\AkunKas, keterangan:?string}
 */
final readonly class HasilPeriksaIuran
{
    /**
     * @param  list<string>  $galat
     * @param  list<Baris>  $baris
     * @param  list<string>  $nonAktif
     * @param  list<string>  $lebihBayar
     * @param  list<string>  $peringatan
     */
    public function __construct(
        public array $galat = [],
        public array $baris = [],
        public array $nonAktif = [],
        public array $lebihBayar = [],
        public array $peringatan = [],
    ) {}

    public function bisaImpor(): bool
    {
        return $this->galat === [] && $this->baris !== [];
    }

    public function total(): int
    {
        return array_sum(array_map(fn ($b) => array_sum($b['pecahan']), $this->baris));
    }

    /** @return array<int,int> jumlah pembayaran per tahun iuran */
    public function perTahun(): array
    {
        $hasil = array_count_values(array_column($this->baris, 'tahun'));
        ksort($hasil);

        return $hasil;
    }

    /** @return array<string,int> jumlah pembayaran per akun kas */
    public function perAkun(): array
    {
        return array_count_values(array_map(fn ($b) => $b['akun']->value, $this->baris));
    }
}
