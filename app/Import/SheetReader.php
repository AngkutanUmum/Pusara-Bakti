<?php

namespace App\Import;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class SheetReader
{
    /**
     * Baris berisi sel bernilai (nomor baris Excel → [indeks kolom 0-based → nilai]).
     * Baris yang seluruhnya kosong tidak di-yield. Sel rumus memakai nilai tersimpan terakhir
     * (yang dilihat pengguna di Excel); bila tidak ada, dihitung ulang; bila gagal, teks rumusnya.
     * Angka berformat tanggal menjadi CarbonImmutable; angka lain tetap angka. Karena itu format sel
     * ikut dibaca (bukan read-data-only).
     *
     * @return iterable<int, array<int, mixed>>
     */
    public static function baris(string $path, string $sheet): iterable
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setLoadSheetsOnly([$sheet]);
        $book = $reader->load($path);
        $ws = $book->getSheetByName($sheet)
            ?? throw new InvalidArgumentException("Sheet '{$sheet}' tidak ada di {$path}");

        try {
            foreach ($ws->getRowIterator() as $row) {
                $sel = [];
                foreach ($row->getCellIterator() as $cell) {
                    $nilai = self::nilai($cell);
                    if ((is_int($nilai) || is_float($nilai)) && ExcelDate::isDateTime($cell, $nilai)) {
                        $nilai = CarbonImmutable::instance(ExcelDate::excelToDateTimeObject($nilai));
                    }
                    if ($nilai !== null && $nilai !== '') {
                        $sel[Coordinate::columnIndexFromString($cell->getColumn()) - 1] = $nilai;
                    }
                }
                if ($sel) {
                    yield $row->getRowIndex() => $sel;
                }
            }
        } finally {
            // Spreadsheet punya referensi melingkar; tanpa ini setiap sheet yang dibaca tertahan di memori
            // (impor penuh workbook asli melewati 128 MB).
            $book->disconnectWorksheets();
            unset($ws, $book);
        }
    }

    private static function nilai(Cell $cell): mixed
    {
        if (! $cell->isFormula()) {
            $v = $cell->getValue();

            return $v instanceof RichText ? $v->getPlainText() : $v;
        }
        $tersimpan = $cell->getOldCalculatedValue();
        if ($tersimpan !== null) {
            return $tersimpan;
        }
        try {
            return $cell->getCalculatedValue();
        } catch (Throwable) {
            return $cell->getValue();
        }
    }
}
