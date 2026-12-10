<?php

namespace App\Filament\Resources;

use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\PembayaranResource\Pages;
use App\Filament\Support\FormPengurus;
use App\Filament\Support\TabelPengurus;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use App\Services\PembayaranService;
use App\Support\Rupiah;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PembayaranResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'pembayaran';

    protected static ?string $model = Pembayaran::class;

    protected static ?string $modelLabel = 'Pembayaran';

    protected static ?string $pluralModelLabel = 'Pembayaran';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    public static function form(Form $form): Form
    {
        $isiPecahan = function (Get $get, Set $set) {
            $tagihan = Tagihan::find($get('tagihan_id'));
            $tarif = $tagihan ? TarifIuran::untukTahun($tagihan->tahun) : null;
            $jumlah = FormPengurus::angka($get('jumlah_input')); // "125.000" dan "125000" sama-sama 125000
            if (! $tarif || $jumlah < 1) {
                return;
            }
            foreach (app(PembayaranService::class)->pecah($tarif, $jumlah) as $k => $v) {
                $set($k, $v);
            }
        };

        // Jumlah tidak bisa diubah setelah tersimpan: baris kasnya ikut berubah tanpa persetujuan koreksi_kas.
        // Salah nominal → hapus pembayaran lalu catat ulang.
        $kunciJumlah = 'Nominal tidak bisa diubah. Kalau salah, hapus pembayaran ini lalu catat ulang.';

        return $form->schema([
            // Dicari per ketikan (nama anggota atau tahun), bukan memuat ribuan tagihan sekaligus.
            Select::make('tagihan_id')->label('Tagihan')->disabledOn('edit')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search) => Tagihan::with('anggota')->denganTerbayar()->whereNull('diputihkan_pada')
                    ->where(fn ($q) => $q->whereHas('anggota', fn ($a) => $a->where('nama', 'like', "%{$search}%"))
                        ->orWhere('tahun', 'like', "{$search}%"))
                    ->orderByDesc('tahun')->limit(50)->get()
                    ->mapWithKeys(fn (Tagihan $t) => [$t->id => self::labelTagihan($t)])->all())
                ->getOptionLabelUsing(fn ($value) => ($t = Tagihan::with('anggota')->find($value)) ? self::labelTagihan($t) : null)
                ->required()->live()->afterStateUpdated($isiPecahan),
            FormPengurus::rupiah('jumlah_input')->label('Jumlah dibayar')->dehydrated(false)
                ->afterStateUpdated($isiPecahan)->hiddenOn('edit')
                ->helperText('Boleh ditulis 125000 atau 125.000. Iuran, Infaq Yayasan, dan Infaq PB terisi otomatis dan masih bisa diubah.'),
            FormPengurus::rupiah('iuran', 0)->label('Iuran')->default(0)->required()
                ->disabledOn('edit')->hint(fn (string $operation) => $operation === 'edit' ? $kunciJumlah : null)
                ->helperText('Contoh: 115000 atau 115.000.')
                ->rules([fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                    if (FormPengurus::angka($get('iuran')) + FormPengurus::angka($get('infaq_yayasan')) + FormPengurus::angka($get('infaq_pb')) <= 0) {
                        $fail('Total iuran, Infaq Yayasan, dan Infaq PB harus lebih dari 0.');
                    }
                }]),
            FormPengurus::rupiah('infaq_yayasan', 0)->label('Infaq Yayasan')->default(0)->required()
                ->disabledOn('edit')->helperText('Contoh: 6000 atau 6.000.'),
            FormPengurus::rupiah('infaq_pb', 0)->label('Infaq PB')->default(0)->required()
                ->disabledOn('edit')->helperText('Contoh: 4000 atau 4.000.'),
            // Tanggal ikut terkunci: mengubahnya memindahkan baris kas ke periode lain tanpa persetujuan.
            FormPengurus::tanggalHariIni('tanggal')->label('Tanggal')->disabledOn('edit'),
            Select::make('akun')->label('Akun kas')
                ->options(['bsi' => 'BSI', 'tunai' => 'Tunai'])->required()
                ->visibleOn('create'),
            TextInput::make('tahap')->label('Tahap')->numeric()->minValue(1),
            Textarea::make('keterangan')->label('Keterangan')->columnSpanFull(),
            FormPengurus::bukti()->visibleOn('create'),
        ]);
    }

    private static function labelTagihan(Tagihan $t): string
    {
        return "{$t->tahun} — {$t->anggota->nama} (sisa ".Rupiah::format($t->sisa()).')';
    }

    public static function table(Table $table): Table
    {
        return TabelPengurus::bawaan($table)
            ->modifyQueryUsing(fn ($query) => $query->with(['tagihan.anggota', 'kas']))
            ->columns([
                TabelPengurus::tanggal('tanggal')->label('Tanggal')->sortable(),
                TabelPengurus::nama('tagihan.anggota.nama')->label('Anggota')->searchable(),
                TabelPengurus::sekunder(TextColumn::make('tagihan.tahun')->label('Tahun')),
                TabelPengurus::sekunder(TextColumn::make('tahap')->label('Tahap')),
                TabelPengurus::rupiah('iuran')->label('Iuran'),
                TabelPengurus::sekunder(TabelPengurus::rupiah('infaq_yayasan')->label('Infaq Yayasan')),
                TabelPengurus::sekunder(TabelPengurus::rupiah('infaq_pb')->label('Infaq PB')),
                TabelPengurus::rupiah('jumlah')->label('Jumlah'),
                TabelPengurus::bukti(fn (Pembayaran $p) => $p->kas->first()),
            ])
            ->actions([EditAction::make(), DeleteAction::make()->using(fn (Pembayaran $record) => self::hapusLewatService($record))])
            ->defaultSort('tanggal', 'desc');
    }

    /** Hapus lewat PembayaranService; false (tanpa menghapus) bila kasnya butuh persetujuan koreksi_kas. */
    public static function hapusLewatService(Pembayaran $record): bool
    {
        try {
            app(PembayaranService::class)->hapus($record);

            return true;
        } catch (PersetujuanDiperlukanException $e) {
            TawarkanPersetujuan::kirim($e, judul: 'Pembayaran belum dihapus', awalan: '');

            return false;
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPembayaran::route('/'),
            'create' => Pages\CreatePembayaran::route('/create'),
            'edit' => Pages\EditPembayaran::route('/{record}/edit'),
        ];
    }
}
