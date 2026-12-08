<?php

namespace App\Import;

/** Jumlah baris yang dibuat dalam satu kali impor (bukan total di basis data). */
final readonly class ImportHasil
{
    public function __construct(
        public int $anggota = 0,
        public int $pembayaran = 0,
        public int $isu = 0,
        public int $kas = 0,
    ) {}
}
