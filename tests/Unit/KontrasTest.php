<?php

use App\Support\Kontras;

it('hitam_di_putih_21', fn () => expect(Kontras::rasio('#000000', '#FFFFFF'))->toEqualWithDelta(21.0, 0.01));
it('abu777_di_putih_di_bawah_4_5', function () {
    expect(Kontras::rasio('#777777', '#FFFFFF'))->toEqualWithDelta(4.48, 0.01)->toBeLessThan(4.5);
});
it('rasio_simetris', fn () => expect(Kontras::rasio('#1F5C45', '#FBF7F0'))->toBe(Kontras::rasio('#FBF7F0', '#1F5C45')));
it('menerima_hex_tiga_digit_tanpa_tanda_pagar', fn () => expect(Kontras::rasio('000', 'fff'))->toEqualWithDelta(21.0, 0.01));
