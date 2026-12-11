<?php

namespace App\Filament\Resources\TagihanResource\Pages;

use App\Enums\AkunKas;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\TagihanResource;
use App\Filament\Support\FormPengurus;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\Tagihan;
use App\Services\PembayaranService;
use App\Services\TagihanService;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;
use RuntimeException;

class ListTagihan extends ListRecords
{
    protected static string $resource = TagihanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            FormPengurus::labelLangkah(Action::make('catatPembayaran')
                ->label('Catat pembayaran')
                ->icon('heroicon-o-banknotes')
                ->visible(fn () => auth()->user()?->bisaUbah() ?? false)
                ->modalDescription('Pembayaran per KK otomatis melunasi tagihan tertua dulu, kepala keluarga lebih dulu. Kelebihan dicatat sebagai Infaq.')
                ->steps(FormPengurus::langkah([
                    Select::make('kartu_keluarga_id')->label('Kartu keluarga (nama kepala)')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Anggota::has('kepalaDari')->with('kartuKeluarga')
                            ->where('nama', 'like', "%{$search}%")->orderBy('nama')->limit(50)->get()
                            ->mapWithKeys(fn (Anggota $k) => [$k->kartu_keluarga_id => "{$k->nama} — {$k->labelWilayah()}"])->all())
                        ->getOptionLabelUsing(fn ($value) => KartuKeluarga::find($value)?->kepala?->nama)
                        ->live()
                        ->helperText(fn ($get) => ($kk = KartuKeluarga::find($get('kartu_keluarga_id')))
                            ? 'Sisa tagihan KK: '.Rupiah::format((int) Tagihan::denganTerbayar()->where('kartu_keluarga_id', $kk->id)->get()->sum->sisa())
                            : null),
                    FormPengurus::rupiah('jumlah')->label('Jumlah dibayar')->required(),
                    FormPengurus::tanggalHariIni('tanggal')->label('Tanggal'),
                    Select::make('akun')->label('Akun kas')->options(['bsi' => 'BSI', 'tunai' => 'Tunai'])->required(),
                    FormPengurus::bukti(),
                    TextInput::make('keterangan')->label('Keterangan')->maxLength(100),
                ], fn (array $d) => 'Catat pembayaran iuran '.Rupiah::format(FormPengurus::angka($d['jumlah'] ?? 0))
                    .' dari KK '.(KartuKeluarga::find($d['kartu_keluarga_id'] ?? null)?->kepala?->nama ?? '-')
                    .(filled($d['tanggal'] ?? null) ? ' pada '.Carbon::parse($d['tanggal'])->translatedFormat('j M Y') : '').'?'))
                ->action(function (array $data) {
                    abort_unless(auth()->user()?->bisaUbah(), 403);
                    $kode = app(PembayaranService::class)->bayar(
                        KartuKeluarga::findOrFail($data['kartu_keluarga_id']), Carbon::parse($data['tanggal']),
                        FormPengurus::angka($data['jumlah']), AkunKas::from($data['akun']), $data['keterangan'] ?? null, bukti: $data['bukti'] ?? null,
                    );
                    FormPengurus::sukses("Pembayaran iuran {$kode}", FormPengurus::angka($data['jumlah']), $data['tanggal'],
                        KasTransaksiResource::getUrl('index', ['tableSearch' => $kode]));
                })),
            Action::make('buatTagihan')
                ->label('Buat tagihan tahun …')
                ->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()?->bisaUbah() ?? false)
                ->form([
                    TextInput::make('tahun')->label('Tahun')->numeric()->required()
                        ->minValue(2000)->maxValue(2100)->default((int) date('Y')),
                ])
                ->action(function (array $data) {
                    abort_unless(auth()->user()?->bisaUbah(), 403);

                    try {
                        $n = app(TagihanService::class)->buatUntukTahun((int) $data['tahun']);
                    } catch (RuntimeException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title("{$n} tagihan tahun {$data['tahun']} dibuat")->send();
                }),
        ];
    }
}
