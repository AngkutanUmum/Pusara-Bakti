<?php

namespace App\Filament\Anggota\Resources\PermintaanSayaResource\Pages;

use App\Enums\JenisPerubahan;
use App\Enums\StatusPermintaan;
use App\Exceptions\PermintaanPerubahanException;
use App\Filament\Anggota\Resources\PermintaanSayaResource;
use App\Models\Anggota;
use App\Models\PermintaanPerubahan;
use App\Services\PermintaanPerubahanService;
use App\Support\NomorWa;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Components\Wizard\Step;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * Formulir bertahap: pilih jenis -> isi bidang yang relevan -> periksa dulu -> kirim -> layar terkirim.
 * Aturan bisnis tetap di PermintaanPerubahanService::ajukan.
 */
class CreatePermintaanSaya extends CreateRecord
{
    protected static string $resource = PermintaanSayaResource::class;

    protected static string $view = 'filament.anggota.permintaan-buat';

    protected static bool $canCreateAnother = false;

    public bool $terkirim = false;

    public function getTitle(): string
    {
        return __('istilah_anggota.ajukan_perubahan');
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    /** Sudah mencapai batas permintaan menunggu: formulir tidak ditampilkan sama sekali. */
    public function sudahBatas(): bool
    {
        return PermintaanPerubahan::where('anggota_id', $this->anggota()->id)
            ->where('status', StatusPermintaan::Menunggu->value)
            ->count() >= PermintaanPerubahanService::MAKS_MENUNGGU;
    }

    public function form(Form $form): Form
    {
        $jenis = fn (JenisPerubahan ...$j) => fn ($get) => in_array($get('jenis'), array_map(fn ($x) => $x->value, $j), true);
        $kontak = $jenis(JenisPerubahan::UbahKontak);
        $ubahKel = $jenis(JenisPerubahan::UbahAnggota);
        $tambahKel = $jenis(JenisPerubahan::TambahAnggota);
        $kel = $jenis(JenisPerubahan::UbahAnggota, JenisPerubahan::TambahAnggota);
        $lainnya = $jenis(JenisPerubahan::Lainnya);
        $t = fn (string $k) => __("istilah_anggota.{$k}");

        return parent::form($form)->columns(null)->schema([
            Wizard::make([
                Step::make($t('langkah_pilih'))->schema([
                    Radio::make('jenis')->label($t('pilih_jenis'))->required()
                        ->options(collect(JenisPerubahan::cases())->mapWithKeys(fn ($j) => [$j->value => $t("jenis_{$j->value}")])->all())
                        ->descriptions(collect(JenisPerubahan::cases())->mapWithKeys(fn ($j) => [$j->value => $t("jenis_{$j->value}_keterangan")])->all())
                        ->extraAttributes(['class' => 'pilihan-kartu']),
                ]),
                Step::make($t('langkah_isi'))->schema([
                    TextInput::make('no_wa')->label($t('no_wa_baru'))->helperText($t('no_wa_contoh'))
                        ->tel()->autocomplete('tel')->maxLength(20)
                        ->visible($kontak)->requiredWithout('alamat')
                        ->validationMessages(['required_without' => $t('kontak_kosong')])
                        ->rule(fn () => function (string $attr, $value, \Closure $fail) use ($t) {
                            if (filled($value) && NomorWa::normalisasi($value) === null) {
                                $fail($t('no_wa_tidak_dikenali'));
                            }
                        }),
                    Textarea::make('alamat')->label($t('alamat_baru'))->rows(3)->maxLength(255)
                        ->autocomplete('street-address')->visible($kontak),
                    Select::make('target_anggota_id')->label($t('anggota_keluarga'))
                        ->visible($ubahKel)->required($ubahKel)
                        ->options(fn () => $this->satuKk()->pluck('nama', 'id')->all()),
                    TextInput::make('nama')->label($t('nama'))->maxLength(255)
                        ->visible($kel)->required($tambahKel),
                    TextInput::make('hubungan')->label($t('hubungan'))->helperText('Contoh: anak, menantu, cucu')->maxLength(100)
                        ->visible($kel)->required($tambahKel),
                    Radio::make('jenis_kelamin')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])
                        ->visible($tambahKel)->required($tambahKel),
                    Textarea::make('catatan')->label($t('catatan'))->rows(3)->maxLength(1000)
                        ->required($lainnya),
                ]),
                Step::make($t('langkah_periksa'))->schema([
                    Placeholder::make('ringkasan')->hiddenLabel()
                        ->content(fn ($get) => new HtmlString(view('filament.anggota.permintaan-periksa', [
                            'baris' => $this->ringkasan($get),
                        ])->render())),
                ]),
            ])
                ->nextAction(fn (Action $action) => $action->label($t('lanjut'))->size('xl'))
                ->previousAction(fn (Action $action) => $action->label($t('ubah'))->size('xl'))
                ->submitAction(new HtmlString(view('filament.anggota.permintaan-kirim')->render())),
        ]);
    }

    /** @return array<string, string> label => nilai, hanya bidang yang relevan dan terisi. */
    private function ringkasan(callable $get): array
    {
        $jenis = JenisPerubahan::tryFrom((string) $get('jenis'));
        if (! $jenis) {
            return [];
        }
        $t = fn (string $k) => __("istilah_anggota.{$k}");

        $baris = [
            $t('jenis_perubahan') => $t("jenis_{$jenis->value}"),
            $t('no_wa_baru') => $jenis === JenisPerubahan::UbahKontak && filled($get('no_wa'))
                ? (NomorWa::normalisasi($get('no_wa')) ?? $get('no_wa')) : null,
            $t('alamat_baru') => $jenis === JenisPerubahan::UbahKontak ? $get('alamat') : null,
            $t('anggota_keluarga') => $jenis === JenisPerubahan::UbahAnggota && $get('target_anggota_id')
                ? $this->satuKk()->find($get('target_anggota_id'))?->nama : null,
            $t('nama') => in_array($jenis, [JenisPerubahan::UbahAnggota, JenisPerubahan::TambahAnggota], true) ? $get('nama') : null,
            $t('hubungan') => in_array($jenis, [JenisPerubahan::UbahAnggota, JenisPerubahan::TambahAnggota], true) ? $get('hubungan') : null,
            'Jenis kelamin' => $jenis === JenisPerubahan::TambahAnggota ? ['L' => 'Laki-laki', 'P' => 'Perempuan'][$get('jenis_kelamin')] ?? null : null,
            $t('catatan') => $get('catatan'),
        ];

        return array_filter($baris, fn ($v) => filled($v));
    }

    /** Anggota selalu diambil dari akun yang masuk, bukan dari isian formulir. */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(PermintaanPerubahanService::class)->ajukan(
                $this->anggota(),
                JenisPerubahan::from($data['jenis']),
                $data,
                isset($data['target_anggota_id']) ? (int) $data['target_anggota_id'] : null,
                $data['catatan'] ?? null,
            );
        } catch (PermintaanPerubahanException $e) {
            Notification::make()->danger()->title('Permintaan tidak dikirim')->body($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }

    protected function afterCreate(): void
    {
        $this->terkirim = true;
    }

    /** Layar terkirim menggantikan pengalihan: create(another: true) menyimpan tanpa redirect. */
    public function create(bool $another = false): void
    {
        parent::create(another: true);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return null;
    }

    /** Orang lain di KK yang sama dengan akun yang masuk. */
    private function satuKk()
    {
        return Anggota::where('kartu_keluarga_id', $this->anggota()->kartu_keluarga_id)
            ->whereKeyNot($this->anggota()->id)->orderBy('nama');
    }

    private function anggota()
    {
        return Auth::guard('anggota')->user()->anggota;
    }
}
