<?php

namespace App\Filament\Resources\KasusResource\RelationManagers;

use App\Enums\AkunKas;
use App\Enums\JenisAlmarhum;
use App\Enums\StatusEkonomi;
use App\Filament\Resources\KasusResource;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\Kasus;
use App\Services\KasusBiayaService;
use App\Support\Rupiah;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BiayaRelationManager extends RelationManager
{
    protected static string $relationship = 'kasTransaksi';

    protected static ?string $title = 'Biaya';

    protected static bool $isLazy = false;

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    private function kasus(): Kasus
    {
        return $this->getOwnerRecord();
    }

    private function admin(): bool
    {
        return auth()->user()?->bisaKelolaKas() ?? false;
    }

    private function staff(): bool
    {
        return auth()->user()?->bisaUbah() ?? false;
    }

    /** Akun untuk kas baru: BSI atau Tunai saja (Lama hanya untuk data impor). */
    private function opsiAkun(): array
    {
        return collect(AkunKas::cases())->reject(fn (AkunKas $a) => $a === AkunKas::Lama)
            ->mapWithKeys(fn (AkunKas $a) => [$a->value => $a === AkunKas::Bsi ? 'BSI' : 'Tunai'])->all();
    }

    /** @return array<int, mixed> */
    private function bidangBayar(): array
    {
        return [
            FormPengurus::tanggalHariIni('tanggal')->label('Tanggal')->maxDate(now()),
            Select::make('akun')->label('Akun')->options($this->opsiAkun())->required(),
            FormPengurus::bukti(),
        ];
    }

    private function bayar(string $judulGalat, string $jenis, int $nominal, mixed $tanggal, callable $panggil): void
    {
        if (KasusResource::jalankan($panggil, $judulGalat)) {
            $this->kasus()->refresh();
            $this->dispatch('kasus-diubah');
            // Baris kas milik kasus tak bisa dibuka dari menu Kas (kebijakan), jadi tautan ke halaman kasus ini.
            FormPengurus::sukses($jenis, $nominal, $tanggal, KasusResource::getUrl('view', ['record' => $this->kasus()]));
        }
    }

    /** Kalimat konfirmasi: "Catat {jenis} Rp … pada 5 Des 2026 untuk {almarhum}?" */
    private function ringkasan(string $jenis, int $nominal, mixed $tanggal): string
    {
        $tgl = filled($tanggal) ? Carbon::parse($tanggal)->translatedFormat('j M Y') : '-';

        return "Catat {$jenis} ".Rupiah::format($nominal)." pada {$tgl} untuk {$this->kasus()->nama_almarhum}?";
    }

    public function table(Table $table): Table
    {
        $svc = fn () => app(KasusBiayaService::class);

        return $table
            ->recordTitleAttribute('uraian')
            ->modifyQueryUsing(fn ($query) => $query->with('kategori')->orderByDesc('tanggal')->orderByDesc('id'))
            ->description(function () {
                $r = $this->kasus()->ringkasanBiaya();

                return 'Masuk '.Rupiah::format($r['masuk']).' · Keluar '.Rupiah::format($r['keluar']).' · Selisih '.Rupiah::format($r['selisih']);
            })
            ->emptyStateHeading('Belum ada biaya')
            ->paginated(false)
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d M Y'),
                TextColumn::make('kategori.nama')->label('Kategori')->description(fn ($record) => $record->uraian),
                TextColumn::make('masuk')->label('Masuk')->formatStateUsing(fn ($state) => $state ? Rupiah::format((int) $state) : '-'),
                TextColumn::make('keluar')->label('Keluar')->formatStateUsing(fn ($state) => $state ? Rupiah::format((int) $state) : '-'),
                TextColumn::make('akun')->label('Akun')->badge()->formatStateUsing(fn ($state) => strtoupper($state->value) === 'BSI' ? 'BSI' : ucfirst($state->value))->toggleable(),
                TabelPengurus::bukti(),
            ])
            ->headerActions(array_map(FormPengurus::labelLangkah(...), [
                Action::make('bayarUangDuka')->label('Bayar uang duka')->icon('heroicon-o-banknotes')->color('primary')->size('lg')
                    ->visible(fn () => $this->admin() && $this->kasus()->jenis_almarhum !== JenisAlmarhum::BukanAnggota
                        && (int) $this->kasus()->uang_duka_nominal > 0 && ! $this->kasus()->uangDukaDibayar())
                    ->modalHeading(fn () => 'Bayar uang duka '.Rupiah::format((int) $this->kasus()->uang_duka_nominal))
                    ->steps($this->langkah('bayarUangDuka', $this->bidangBayar()))
                    ->action(fn (array $data) => $this->bayar('Uang duka gagal dibayar', 'Uang duka', (int) $this->kasus()->uang_duka_nominal, $data['tanggal'],
                        fn () => $svc()->bayarUangDuka($this->kasus(), Carbon::parse($data['tanggal']), AkunKas::from($data['akun']), bukti: $data['bukti'] ?? null))),

                Action::make('ubahUangDuka')->label('Ubah nominal uang duka')->icon('heroicon-o-pencil-square')->color('gray')
                    ->visible(fn () => $this->admin() && $this->kasus()->jenis_almarhum !== JenisAlmarhum::BukanAnggota && ! $this->kasus()->uangDukaDibayar())
                    ->form([FormPengurus::rupiah('uang_duka_nominal')->label('Nominal uang duka')->required()])
                    ->fillForm(fn () => ['uang_duka_nominal' => $this->kasus()->uang_duka_nominal])
                    ->action(function (array $data) use ($svc) {
                        if (KasusResource::jalankan(fn () => $svc()->ubahUangDuka($this->kasus(), (int) $data['uang_duka_nominal']), 'Nominal uang duka gagal disimpan')) {
                            $this->kasus()->refresh();
                            $this->dispatch('kasus-diubah');
                            Notification::make()->success()->title('Nominal uang duka disimpan: '.Rupiah::format((int) $data['uang_duka_nominal']))->send();
                        }
                    }),

                Action::make('tetapkanSantunan')->label('Tetapkan santunan')->icon('heroicon-o-pencil-square')->color('gray')
                    ->visible(fn () => $this->admin() && $this->kasus()->status_ekonomi === StatusEkonomi::TidakMampu && ! $this->kasus()->santunanDibayar())
                    ->form([FormPengurus::rupiah('santunan_nominal')->label('Nominal santunan')->required()])
                    ->fillForm(fn () => ['santunan_nominal' => $this->kasus()->santunan_nominal])
                    ->action(function (array $data) {
                        $this->kasus()->update(['santunan_nominal' => (int) $data['santunan_nominal']]);
                        Notification::make()->success()->title('Nominal santunan disimpan: '.Rupiah::format((int) $data['santunan_nominal']))->send();
                    }),

                Action::make('bayarSantunan')->label('Bayar santunan')->icon('heroicon-o-heart')->color('primary')->size('lg')
                    ->visible(fn () => $this->admin() && $this->kasus()->status_ekonomi === StatusEkonomi::TidakMampu && ! $this->kasus()->santunanDibayar())
                    ->modalHeading(fn () => 'Bayar santunan '.($this->kasus()->santunan_nominal ? Rupiah::format((int) $this->kasus()->santunan_nominal) : '(nominal belum ditetapkan)'))
                    ->steps($this->langkah('bayarSantunan', $this->bidangBayar()))
                    ->action(fn (array $data) => $this->bayar('Santunan gagal dibayar', 'Santunan', (int) $this->kasus()->santunan_nominal, $data['tanggal'],
                        fn () => $svc()->bayarSantunan($this->kasus(), Carbon::parse($data['tanggal']), AkunKas::from($data['akun']), bukti: $data['bukti'] ?? null))),

                Action::make('terimaPembayaran')->label('Terima pembayaran')->icon('heroicon-o-arrow-down-tray')->color('success')->size('lg')
                    ->visible(fn () => $this->admin() && $this->kasus()->jenis_almarhum === JenisAlmarhum::BukanAnggota
                        && $this->kasus()->biayaNonAnggotaTerbayar() < (int) $this->kasus()->biaya_non_anggota_nominal)
                    ->modalHeading(fn () => 'Terima pembayaran (sisa '.Rupiah::format(max(0, (int) $this->kasus()->biaya_non_anggota_nominal - $this->kasus()->biayaNonAnggotaTerbayar())).')')
                    ->steps($this->langkah('terimaPembayaran', array_merge([FormPengurus::rupiah('jumlah')->label('Jumlah')->required()], $this->bidangBayar())))
                    ->fillForm(fn () => ['jumlah' => max(0, (int) $this->kasus()->biaya_non_anggota_nominal - $this->kasus()->biayaNonAnggotaTerbayar())])
                    ->action(fn (array $data) => $this->bayar('Pembayaran gagal dicatat', 'Pembayaran diterima', FormPengurus::angka($data['jumlah']), $data['tanggal'],
                        fn () => $svc()->terimaBiayaNonAnggota($this->kasus(), FormPengurus::angka($data['jumlah']), Carbon::parse($data['tanggal']), AkunKas::from($data['akun']), bukti: $data['bukti'] ?? null))),

                Action::make('biayaLapangan')->label('Catat biaya lapangan')->icon('heroicon-o-receipt-percent')->color('gray')->size('lg')
                    ->visible(fn () => $this->staff())
                    ->steps($this->langkah('biayaLapangan', array_merge([
                        // Ketik bebas; kategori yang sudah ada muncul sebagai saran, yang baru dibuat saat dicatat.
                        TextInput::make('kategori')->label('Kategori')->required()->maxLength(100)
                            ->placeholder('Contoh: Bensin, TPU, Parkir')
                            ->datalist(fn () => $svc()->saranKategoriLapangan()),
                        FormPengurus::rupiah('jumlah')->label('Jumlah')->required(),
                    ], $this->bidangBayar(), [Textarea::make('uraian')->label('Uraian (opsional)')])))
                    ->action(fn (array $data) => $this->bayar('Biaya gagal dicatat', 'Biaya lapangan', FormPengurus::angka($data['jumlah']), $data['tanggal'],
                        fn () => $svc()->catatBiayaLapangan($this->kasus(), $data['kategori'], FormPengurus::angka($data['jumlah']), Carbon::parse($data['tanggal']), AkunKas::from($data['akun']), $data['uraian'] ?? null, bukti: $data['bukti'] ?? null))),
            ]));
    }

    /** Langkah 1 isi data, langkah 2 "Periksa dulu" berisi ringkasan terformat; service hanya dipanggil dari "Ya, catat". */
    private function langkah(string $aksi, array $isian): array
    {
        $nominal = [
            'bayarUangDuka' => ['uang duka', fn () => (int) $this->kasus()->uang_duka_nominal],
            'bayarSantunan' => ['santunan', fn () => (int) $this->kasus()->santunan_nominal],
            'terimaPembayaran' => ['pembayaran', fn (array $d) => FormPengurus::angka($d['jumlah'] ?? 0)],
            'biayaLapangan' => ['biaya lapangan', fn (array $d) => FormPengurus::angka($d['jumlah'] ?? 0)],
        ];
        [$jenis, $hitung] = $nominal[$aksi];

        return FormPengurus::langkah($isian, fn (array $d) => $this->ringkasan($jenis, $hitung($d), $d['tanggal'] ?? null));
    }
}
