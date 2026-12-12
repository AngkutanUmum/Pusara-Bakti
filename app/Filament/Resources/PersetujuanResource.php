<?php

namespace App\Filament\Resources;

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Exceptions\PersetujuanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\PersetujuanResource\Pages;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\Kasus;
use App\Models\Persetujuan;
use App\Models\User;
use App\Services\PengadaanService;
use App\Services\PersetujuanService;
use App\Support\NomorWa;
use App\Support\Rupiah;
use Filament\Actions\Action as HeaderAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Antrean persetujuan Pimpinan. Pimpinan: semua pengajuan (bawaan: menunggu) + Setujui/Tolak.
 * Admin: semua pengajuan (baca) + Batalkan. Staff: pengajuan miliknya + Batalkan.
 */
class PersetujuanResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'persetujuan';

    /** Pimpinan melihat semua yang menunggu keputusannya; peran lain hanya pengajuan sendiri yang masih menunggu. */
    public static function getNavigationBadge(): ?string
    {
        return static::angkaLencana(Persetujuan::where('status', StatusPersetujuan::Menunggu->value)
            ->when(! self::pimpinan(), fn ($q) => $q->where('diajukan_oleh', auth()->id()))->count());
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static ?string $model = Persetujuan::class;

    protected static ?string $slug = 'persetujuan';

    protected static ?string $modelLabel = 'Persetujuan';

    protected static ?string $pluralModelLabel = 'Persetujuan';

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    private static function pengguna(): ?User
    {
        return auth()->user();
    }

    private static function pimpinan(): bool
    {
        return self::pengguna()?->peran === Peran::Pimpinan;
    }

    public static function canViewAny(): bool
    {
        return self::pengguna()?->peran instanceof Peran;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $u = self::pengguna();

        // Staff hanya melihat pengajuannya sendiri; Pimpinan dan Admin melihat semua.
        return ($u && ! self::pimpinan() && ! $u->bisaKelolaKas())
            ? $query->where('diajukan_oleh', $u->id)
            : $query;
    }

    public static function subjekLabel(Persetujuan $p): string
    {
        $s = $p->subjek;
        if ($s === null) {
            return '-';
        }

        return match (true) {
            $s instanceof Kasus => "Kasus {$s->nomor}",
            isset($s->nama) => class_basename($s).": {$s->nama}",
            default => class_basename($s)." #{$s->getKey()}",
        };
    }

    /** Judul kartu Pimpinan dalam kata sehari-hari; nama almarhum dari kasus terkait bila ada (tanpa ubah skema). */
    public static function judulKartu(Persetujuan $p): string
    {
        $kasus = $p->subjek instanceof Kasus ? $p->subjek : null;
        $untuk = $kasus?->nama_almarhum ? 'keluarga almarhum '.$kasus->nama_almarhum : null;

        return match ($p->jenis) {
            JenisPersetujuan::UangDuka => 'Uang duka untuk '.($untuk ?? 'keluarga yang berduka'),
            JenisPersetujuan::Santunan => 'Santunan untuk '.($untuk ?? 'keluarga yang berduka'),
            JenisPersetujuan::Pengadaan => 'Pembelian perlengkapan',
            JenisPersetujuan::Perbaikan => 'Biaya perbaikan',
            JenisPersetujuan::SetoranYayasan => 'Setoran ke Yayasan',
            JenisPersetujuan::Pemutihan => 'Pemutihan tunggakan iuran almarhum '.($p->subjek?->nama ?? ''),
            JenisPersetujuan::KoreksiKas => match ($p->tindakan) {
                'hapus' => 'Hapus catatan kas',
                'ubah' => 'Ubah catatan kas',
                default => 'Koreksi catatan kas',
            },
        };
    }

    /** @return array<string, string> nama Pimpinan => tautan wa.me (Pimpinan tanpa nomor dilewati). */
    public static function tautanPengingat(): array
    {
        $n = Persetujuan::where('status', StatusPersetujuan::Menunggu->value)->count();
        $pesan = "Assalamu'alaikum. Ada {$n} pengajuan persetujuan Pusara Bakti yang menunggu keputusan Bapak/Ibu. Silakan buka aplikasi untuk memeriksanya. Terima kasih.";

        return User::where('peran', Peran::Pimpinan->value)->whereNotNull('no_wa')->where('no_wa', '!=', '')
            ->orderBy('name')->get()
            ->mapWithKeys(fn (User $u) => [$u->name => NomorWa::tautan($u->no_wa, $pesan)])
            ->all();
    }

    public static function aksiPengingat(): HeaderAction
    {
        return HeaderAction::make('pengingat')->label('Kirim pengingat')->icon('heroicon-o-chat-bubble-left-right')->color('gray')
            ->visible(fn () => ! self::pimpinan() && (self::pengguna()?->bisaKelolaKas() ?? false))
            ->modalHeading('Kirim pengingat ke Pimpinan')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(function () {
                $tautan = self::tautanPengingat();
                if (! $tautan) {
                    return new HtmlString('<p>Belum ada Pimpinan dengan nomor WA.</p>');
                }
                $baris = collect($tautan)->map(fn ($url, $nama) => '<li><a class="text-primary-600 underline" target="_blank" rel="noopener" href="'.e($url).'">'.e($nama).'</a></li>')->implode('');

                return new HtmlString('<p>Klik nama untuk membuka WhatsApp dengan pesan siap kirim:</p><ul class="list-disc pl-6 mt-2 space-y-1">'.$baris.'</ul>');
            });
    }

    private static function jalankan(callable $aksi, string $judulGalat): bool
    {
        try {
            $aksi(app(PersetujuanService::class), self::pengguna());

            return true;
        } catch (PersetujuanException $e) {
            Notification::make()->danger()->title($judulGalat)->body($e->getMessage())->persistent()->send();

            return false;
        }
    }

    private static function bisaBatalkan(Persetujuan $p): bool
    {
        $u = self::pengguna();

        return match ($p->status) {
            StatusPersetujuan::Menunggu => $p->diajukan_oleh === $u?->id,
            StatusPersetujuan::Disetujui => ($u?->bisaKelolaKas() ?? false),
            default => false,
        };
    }

    public static function table(Table $table): Table
    {
        // Pimpinan hanya melihat kartu (tanpa kontrol filter); filter sisa dari sesi bisa mengosongkan antrean tanpa jalan keluar.
        return TabelPengurus::bawaan($table)
            ->persistFiltersInSession(fn () => ! self::pimpinan())
            ->persistSearchInSession(fn () => ! self::pimpinan())
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['subjek', 'pemohon', 'pemutus']))
            ->defaultSort('diajukan_pada', 'desc')
            ->columns([
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (JenisPersetujuan $state) => $state->label()),
                TabelPengurus::rupiah('jumlah')->label('Jumlah')->sortable(),
                TextColumn::make('uraian')->label('Uraian')->wrap()->searchable(),
                TextColumn::make('subjek')->label('Untuk')->state(fn (Persetujuan $record) => self::subjekLabel($record)),
                TabelPengurus::sekunder(TextColumn::make('pemohon.name')->label('Pemohon')),
                TextColumn::make('diajukan_pada')->label('Diajukan')->dateTime('j M Y H:i')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (StatusPersetujuan $state) => $state->label())
                    ->color(fn (StatusPersetujuan $state) => $state->warna()),
                TabelPengurus::sekunder(TextColumn::make('pemutus.name')->label('Diputuskan oleh')->placeholder('-')),
                TabelPengurus::sekunder(TextColumn::make('catatan_keputusan')->label('Catatan Pimpinan')->placeholder('-')->wrap()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')
                    ->options(collect(StatusPersetujuan::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('jenis')->label('Jenis')
                    ->options(collect(JenisPersetujuan::cases())->mapWithKeys(fn ($j) => [$j->value => $j->label()])->all()),
            ])
            ->actions([
                Action::make('setujui')->label('Setujui')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Persetujuan $record) => self::pimpinan() && $record->status === StatusPersetujuan::Menunggu)
                    ->form([Textarea::make('catatan')->label('Catatan (opsional)')->maxLength(1000)])
                    ->action(function (Persetujuan $record, array $data) {
                        abort_unless(self::pimpinan(), 403);
                        if (self::jalankan(fn (PersetujuanService $svc, User $u) => $svc->setujui($record, $u, $data['catatan'] ?? null), 'Pengajuan tidak dapat disetujui')) {
                            Notification::make()->success()->title(__('form_pengurus.disetujui'))->send();
                        }
                    }),
                Action::make('tolak')->label('Tolak')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Persetujuan $record) => self::pimpinan() && $record->status === StatusPersetujuan::Menunggu)
                    ->form([Textarea::make('catatan')->label('Alasan penolakan')->required()->maxLength(1000)])
                    ->action(function (Persetujuan $record, array $data) {
                        abort_unless(self::pimpinan(), 403);
                        if (self::jalankan(fn (PersetujuanService $svc, User $u) => $svc->tolak($record, $u, $data['catatan']), 'Pengajuan tidak dapat ditolak')) {
                            Notification::make()->success()->title('Ditolak. Alasan Bapak/Ibu sudah dicatat.')->send();
                        }
                    }),
                // Pengadaan/perbaikan disetujui: bendahara mencatat belanjanya; barang bertambah / perbaikan dimulai saat itu.
                FormPengurus::labelLangkah(Action::make('catatBelanja')->label('Catat belanja')->icon('heroicon-o-banknotes')->color('primary')
                    ->visible(fn (Persetujuan $record) => (auth()->user()?->bisaKelolaKas() ?? false) && $record->status === StatusPersetujuan::Disetujui
                        && in_array($record->jenis, [JenisPersetujuan::Pengadaan, JenisPersetujuan::Perbaikan], true))
                    ->steps(FormPengurus::langkah([
                        FormPengurus::rupiah('nominal')->label('Nominal belanja')->required()
                            ->default(fn (?Persetujuan $record) => $record?->jumlah)
                            ->helperText(fn (?Persetujuan $record) => 'Paling banyak '.Rupiah::format((int) $record?->jumlah).' (yang disetujui).'),
                        FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
                        Select::make('akun')->label('Akun kas')->options(['bsi' => 'BSI', 'tunai' => 'Tunai'])->required(),
                        FormPengurus::bukti(),
                    ], fn (array $d, ?Persetujuan $r) => 'Catat belanja '.Rupiah::format(FormPengurus::angka($d['nominal'] ?? 0))
                        .' untuk '.($r?->subjek?->nama ?? 'barang').' ('.$r?->jumlah_barang.')?'))
                    ->action(function (Persetujuan $record, array $data) {
                        try {
                            app(PengadaanService::class)->catatBelanja($record, Carbon::parse($data['tanggal']), AkunKas::from($data['akun']),
                                FormPengurus::angka($data['nominal']), auth()->user(), $data['bukti'] ?? null);
                            FormPengurus::sukses('Belanja '.$record->jenis->label(), FormPengurus::angka($data['nominal']), $data['tanggal']);
                        } catch (ValidationException|PersetujuanDiperlukanException|\LogicException $e) {
                            Notification::make()->danger()->title('Belanja belum dicatat')->body($e->getMessage())->persistent()->send();
                        }
                    })),
                Action::make('batalkan')->label('Batalkan')->icon('heroicon-o-no-symbol')->color('gray')
                    ->visible(fn (Persetujuan $record) => self::bisaBatalkan($record))
                    ->requiresConfirmation()
                    ->action(function (Persetujuan $record) {
                        abort_unless(self::bisaBatalkan($record), 403);
                        if (self::jalankan(fn (PersetujuanService $svc, User $u) => $svc->batalkan($record, $u), 'Pengajuan tidak dapat dibatalkan')) {
                            Notification::make()->success()->title('Pengajuan dibatalkan')->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPersetujuan::route('/')];
    }
}
