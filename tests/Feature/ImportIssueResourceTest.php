<?php

use App\Enums\Peran;
use App\Filament\Resources\ImportIssueResource;
use App\Filament\Resources\ImportIssueResource\Pages\ListImportIssues;
use App\Models\ImportIssue;
use App\Models\User;
use Livewire\Livewire;

function isuUji(string $jenis, string $sheet = 'rt1'): ImportIssue
{
    return ImportIssue::create(['sheet' => $sheet, 'baris' => 5, 'jenis' => $jenis, 'pesan' => "Pesan {$jenis}"]);
}

beforeEach(function () {
    $this->a = isuUji('nama_mirip');
    $this->b = isuUji('rekonsiliasi', 'Resume');
    $this->c = isuUji('rekonsiliasi', '2023');
});

it('admin_melihat_daftar_dan_menyaring_per_jenis_dan_sheet', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    Livewire::test(ListImportIssues::class)
        ->assertCanSeeTableRecords([$this->a, $this->b, $this->c])
        ->filterTable('jenis', 'rekonsiliasi')
        ->assertCanSeeTableRecords([$this->b, $this->c])
        ->assertCanNotSeeTableRecords([$this->a])
        ->filterTable('sheet', 'Resume')
        ->assertCanSeeTableRecords([$this->b])
        ->assertCanNotSeeTableRecords([$this->c]);
});

it('admin_menandai_isu_selesai_satu_dan_massal', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    Livewire::test(ListImportIssues::class)
        ->callTableAction('tandaiSelesai', $this->a)
        ->filterTable('selesai', false)
        ->assertCanNotSeeTableRecords([$this->a])
        ->callTableBulkAction('tandaiSelesaiMassal', [$this->b, $this->c]);

    expect(ImportIssue::where('selesai', true)->count())->toBe(3);
});

it('staff_dan_pimpinan_tidak_bisa_membuka_isu_impor', function (Peran $peran) {
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user);

    // Pesan isu memuat nama anggota, baris pembayaran dan kas: hanya admin/bendahara.
    $this->get(ImportIssueResource::getUrl('index'))->assertForbidden();

    expect($user->can('viewAny', ImportIssue::class))->toBeFalse()
        ->and($user->can('view', $this->a))->toBeFalse()
        ->and($user->can('update', $this->a))->toBeFalse()
        ->and(ImportIssue::where('selesai', true)->exists())->toBeFalse();
})->with([Peran::Staff, Peran::Pimpinan]);

it('admin_bisa_membuka_halaman_isu_impor', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    $this->get(ImportIssueResource::getUrl('index'))->assertOk();
});
