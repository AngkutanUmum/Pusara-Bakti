<?php

use App\Support\NomorWa;

it('menormalkan_berbagai_format_ke_plus62', function (string $mentah) {
    expect(NomorWa::normalisasi($mentah))->toBe('+628123456789');
})->with(['0812-3456-789', '+62 812 3456 789', '62812 3456 789', '(0812) 3456789', '+62 (0)812 3456 789', '+62 0812-3456-789', '620812 3456 789']);

it('mengembalikan_null_bila_kosong_atau_tidak_valid', function (?string $mentah) {
    expect(NomorWa::normalisasi($mentah))->toBeNull();
})->with(['', null, 'abc', '0812', '08123456789012345']);

it('membuat_tautan_wa_me', function () {
    expect(NomorWa::tautan('+628123456789', 'Halo A&B'))
        ->toBe('https://wa.me/628123456789?text=Halo%20A%26B');
});
