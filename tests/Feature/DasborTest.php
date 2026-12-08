<?php

use App\Enums\Peran;
use App\Filament\Widgets\KepatuhanWidget;
use App\Filament\Widgets\SaldoKasWidget;
use App\Filament\Widgets\TitipanYayasanWidget;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;

function jadwal(string $perintah): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $e) => str_contains($e->command, $perintah));
}

it('pimpinan_melihat_tiga_widget', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    $judul = [
        SaldoKasWidget::class => ['Saldo Kas', 'Total Saldo Kas', 'Rp 0'],
        KepatuhanWidget::class => ['Kepatuhan Iuran', 'Persentase Lunas', '0%'],
        TitipanYayasanWidget::class => ['Titipan Yayasan', 'Sisa Titipan', 'Rp 0'],
    ];

    foreach ($judul as $widget => $teks) {
        expect($widget::canView())->toBeTrue();
        $uji = Livewire::test($widget)->assertOk();
        foreach ($teks as $t) {
            $uji->assertSee($t);
        }
    }

    expect(Filament\Facades\Filament::getPanel('admin')->getWidgets())
        ->toContain(SaldoKasWidget::class, KepatuhanWidget::class, TitipanYayasanWidget::class);
    test()->get('/admin')->assertOk();
});

it('widget_tidak_menampilkan_aksi_ubah', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    foreach ([SaldoKasWidget::class, KepatuhanWidget::class, TitipanYayasanWidget::class] as $widget) {
        Livewire::test($widget)
            ->assertDontSee('/edit')
            ->assertDontSee('/create')
            ->assertDontSee('<form', false)
            ->assertDontSee('<button', false)
            ->assertDontSee('Ubah')
            ->assertDontSee('Tambah')
            ->assertDontSee('Hapus');
    }
});

it('jadwal_backup_harian_terdaftar', function () {
    $run = jadwal('backup:run');
    expect($run)->not->toBeNull()
        ->and($run->expression)->toBe('0 2 * * *')
        ->and($run->timezone)->toBe('Asia/Jakarta');

    $clean = jadwal('backup:clean');
    expect($clean)->not->toBeNull()
        ->and($clean->expression)->toBe('0 0 * * 0');
});
