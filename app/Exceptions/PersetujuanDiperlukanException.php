<?php

namespace App\Exceptions;

use App\Enums\JenisPersetujuan;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Dilempar PersetujuanService::pakai bila transaksi uang butuh persetujuan Pimpinan
 * yang belum tersedia/tidak cocok. Membawa jenis, jumlah, dan subjek agar UI bisa
 * menawarkan "Ajukan persetujuan" dengan isian yang sama.
 */
class PersetujuanDiperlukanException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly JenisPersetujuan $jenis,
        public readonly int $jumlah,
        public readonly ?Model $subjek = null,
        public readonly ?string $tindakan = null,
    ) {
        parent::__construct($message);
    }
}
