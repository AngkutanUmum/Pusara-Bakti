<?php

use App\Import\IndoDate;

it('mengenali_format_tanggal_campur', function (mixed $nilai, ?string $harapan) {
    expect(IndoDate::parse($nilai)?->toDateString())->toBe($harapan);
})->with([
    '3 Juli 23' => ['3 Juli 23', '2023-07-03'],
    '15 Des23' => ['15 Des23', '2023-12-15'],
    '13 Okt   23' => ['13 Okt   23', '2023-10-13'],
    '5 Juli 2023' => ['5 Juli 2023', '2023-07-05'],
    'iso' => ['2023-07-12', '2023-07-12'],
    'serial excel' => [45119, '2023-07-12'],
    'DateTimeInterface' => [new DateTimeImmutable('2023-07-12 15:30'), '2023-07-12'],
    'teks bebas' => ['abc', null],
    'kosong' => [null, null],
    "hh-bb-'tt (buku kas)" => ["07-01-'17", '2017-01-07'],
    'hh/bb/tttt' => ['10/1/2017', '2017-01-10'],
    'bulan mustahil' => ["01-13-'17", null],
    'Agst' => ['12 Agst 17', '2017-08-12'],
    'Aprl' => ['2 Aprl 2019', '2019-04-02'],
    'tanggal mustahil' => ['31 Feb 23', null],
]);
