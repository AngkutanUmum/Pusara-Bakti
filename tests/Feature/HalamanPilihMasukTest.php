<?php

use Filament\Facades\Filament;

it('halaman depan menawarkan pilihan masuk anggota dan pengurus', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(Filament::getPanel('anggota')->getLoginUrl(), false)
        ->assertSee(Filament::getPanel('admin')->getLoginUrl(), false)
        ->assertSee('Anggota')
        ->assertSee('Pengurus');
});
