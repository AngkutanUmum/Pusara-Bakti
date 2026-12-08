<?php

namespace App\Filament\Pages;

use App\Enums\AkunKas;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\PembayaranResource;
use App\Import\ImporIuran as Impor;
use App\Support\Rupiah;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Actions\Action as AksiNotifikasi;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bendahara mengimpor pembayaran iuran 2025+ dari Excel: Periksa dulu, baru Impor. */
class ImporIuran extends Page implements HasForms
{
    use InteractsWithForms;
    use MenuPengurus;

    protected static string $kunciMenu = 'impor_iuran';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $title = 'Impor iuran';

    protected static ?string $slug = 'impor-iuran';

    protected static string $view = 'filament.pages.impor-iuran';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** Ringkasan hasil Periksa untuk tampilan (array biasa agar bisa disimpan Livewire). */
    public ?array $hasil = null;

    /** Sidik berkas + akun yang lolos Periksa; Impor hanya jalan bila berkas dan akun sekarang sama. */
    public ?string $hashDiperiksa = null;

    /** Nama berkas sementara Livewire yang terpilih sekarang (bukan path), supaya bisa dihapus saat berkas diganti. */
    #[Locked]
    public ?string $namaBerkas = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->bisaKelolaKas() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            FileUpload::make('berkas')->label('Berkas Excel (.xlsx)')
                ->storeFiles(false)
                ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                ->maxSize(2048)->required()
                ->live()->afterStateUpdated(fn () => $this->berkasBaru())
                // Tombol silang memakai jalur hapus Filament yang tidak memicu afterStateUpdated.
                ->deleteUploadedFileUsing(fn () => $this->berkasBaru()),
            Select::make('akun')->label('Akun kas bawaan (bila kolom Akun kosong)')
                ->options([AkunKas::Bsi->value => 'BSI', AkunKas::Tunai->value => 'Tunai'])
                ->required(),
        ]);
    }

    /** Berkas diganti: hapus berkas sementara lama, buang hasil Periksa lama (Impor mati sampai Periksa lagi). */
    private function berkasBaru(): void
    {
        $baru = collect($this->data['berkas'] ?? [])->first();
        $nama = $baru instanceof TemporaryUploadedFile ? $baru->getFilename() : null;
        if ($this->namaBerkas && $this->namaBerkas !== $nama) {
            self::hapusSementara($this->namaBerkas);
        }
        $this->namaBerkas = $nama;
        $this->hasil = $this->hashDiperiksa = null;
    }

    /** Hapus hanya lewat disk livewire-tmp; nama berisi pemisah path ditolak. */
    protected static function hapusSementara(string $nama): void
    {
        if ($nama === basename($nama) && $nama !== '..' && $nama !== '') {
            TemporaryUploadedFile::createFromLivewire($nama)->delete();
        }
    }

    /** @return array{0: TemporaryUploadedFile, 1: AkunKas} */
    private function masukan(): array
    {
        $isi = $this->form->getState();

        return [$isi['berkas'], AkunKas::from($isi['akun'])];
    }

    private function sidik(TemporaryUploadedFile $berkas, AkunKas $akun): string
    {
        return hash_file('sha256', $berkas->getRealPath()).'|'.$akun->value;
    }

    /** Dipakai tampilan: Impor hanya bisa ditekan bila berkas yang terpilih sekarang sama dengan yang diperiksa. */
    public function bisaImpor(): bool
    {
        if (! ($this->hasil['bisa'] ?? false) || ! $this->hashDiperiksa) {
            return false;
        }
        try {
            return $this->sidik(...$this->masukan()) === $this->hashDiperiksa;
        } catch (\Throwable) {
            return false;
        }
    }

    public function periksa(): void
    {
        abort_unless(static::canAccess(), 403);
        [$berkas, $akun] = $this->masukan();
        $h = Impor::periksa($berkas->getRealPath(), $akun);

        $this->hasil = [
            'bisa' => $h->bisaImpor(), 'galat' => $h->galat, 'jumlah' => count($h->baris), 'total' => $h->total(),
            'perTahun' => $h->perTahun(), 'perAkun' => $h->perAkun(), 'nonAktif' => $h->nonAktif, 'lebihBayar' => $h->lebihBayar, 'peringatan' => $h->peringatan,
        ];
        $this->hashDiperiksa = $h->bisaImpor() ? $this->sidik($berkas, $akun) : null;
    }

    public function impor(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->bisaImpor()) {
            Notification::make()->warning()->title('Periksa dulu sebelum mengimpor')
                ->body('Pilih berkas, tekan "Periksa berkas", dan pastikan tidak ada masalah.')->send();

            return;
        }

        [$berkas, $akun] = $this->masukan();
        $h = Impor::impor($berkas->getRealPath(), $akun);
        if (! $h->bisaImpor()) { // data berubah sejak Periksa (mis. sudah tercatat): tampilkan ulang, tak ada yang tertulis.
            $this->periksa();

            return;
        }

        Notification::make()->success()
            ->title('Impor iuran: '.count($h->baris).' pembayaran, total '.Rupiah::format($h->total()).' dicatat')
            ->actions([AksiNotifikasi::make('lihat')->label('Lihat pembayaran')->url(PembayaranResource::getUrl('index'))->button()])
            ->send();
        $berkas->delete();
        $this->hasil = $this->hashDiperiksa = $this->namaBerkas = null;
        $this->form->fill();
    }

    public function unduhTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $buku = new Spreadsheet;
            $buku->getActiveSheet()->fromArray([[...Impor::KATA_KUNCI_WAJIB, ...Impor::KATA_KUNCI_OPSIONAL]]);
            (new Xlsx($buku))->save('php://output');
        }, 'template-impor-iuran.xlsx');
    }
}
