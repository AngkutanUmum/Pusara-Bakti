<?php

use App\Filament\Resources\WilayahResource;
use App\Models\Wilayah;

$wilayah = fn (?string $rw, ?string $rt, ?string $nama) => (new Wilayah)->forceFill(compact('rw', 'rt', 'nama'));

test('label wilayah tidak mengulang kode RW/RT yang sudah ada di nama', function () use ($wilayah) {
    expect(WilayahResource::labelWilayah($wilayah('15', '02', 'RW 15 RT 02')))->toBe('RW 15 RT 02')
        ->and(WilayahResource::labelWilayah($wilayah('Sigma', null, 'Sigma')))->toBe('RW Sigma')
        ->and(WilayahResource::labelWilayah($wilayah('15', '02', '')))->toBe('RW 15 RT 02');
});

test('label wilayah tetap menampilkan nama yang menambah informasi', function () use ($wilayah) {
    expect(WilayahResource::labelWilayah($wilayah('15', '02', 'Mawar')))->toBe('RW 15 RT 02 - Mawar')
        ->and(WilayahResource::labelWilayah(null))->toBe('-');
});
