<?php

namespace App\Filament\Support;

use App\Support\Rupiah;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\MountableAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Components\Wizard\Step;
use Filament\Notifications\Actions\Action as AksiNotifikasi;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\RawJs;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/** Isian dan aksi uang yang tahan salah ketik (lihat "Tugas 5" di docs/design/staff-DESIGN.md). */
class FormPengurus
{
    /**
     * Enter di isian langkah 1 = menekan tombol "Lanjut" milik wizard: blur dulu (isian live(onBlur) tersinkron), lalu
     * klik pembungkus tombol Lanjut yang menjalankan $wire.dispatchFormEvent('wizard::nextStep') (validasi di server).
     * Textarea, kotak centang, radio, dan tombol tidak dicegat. Selektor ada di wizard.blade.php (x-on:click berisi wizard::nextStep).
     */
    public const ENTER_LANJUT = <<<'JS'
if (! $event.defaultPrevented && $event.target.tagName === 'INPUT' && ! ['checkbox', 'radio', 'button', 'submit'].includes($event.target.type)) { $event.preventDefault(); $event.target.blur(); $el.closest('.fi-fo-wizard')?.querySelector('[x-on\\:click*=wizard\\:\\:nextStep]')?.click() }
JS;

    /**
     * Masker Alpine: titik ribuan otomatis. Bila ketikan memuat selain angka dan titik (mis. koma dari tempelan
     * "1,250,000"), masker dimatikan ("false") sehingga ketikan apa adanya sampai ke server dan ditolak dengan
     * pesan jelas, bukan diam-diam dipotong jadi "1". Pemisah desimal '#' tak pernah muncul, jadi tak ada digit terbuang.
     */
    public const MASKER = '/[^0-9.]/.test($input) ? \'false\' : $money($input, \'#\', \'.\', 0)';

    /**
     * Isian rupiah: awalan Rp, papan angka di HP, titik ribuan otomatis. `1250000` dan `1.250.000`
     * sama-sama tersimpan 1250000; `1,250,000` dan huruf ditolak. $minimal 1 untuk jumlah wajib, 0 bila boleh kosong.
     */
    public static function rupiah(string $nama, int $minimal = 1): TextInput
    {
        return TextInput::make($nama)
            ->prefix('Rp')->inputMode('numeric')
            ->mask(RawJs::make(self::MASKER))
            ->stripCharacters('.')
            ->live(onBlur: true)
            ->numeric()->integer()->minValue($minimal)
            ->validationMessages([
                'numeric' => __('form_pengurus.angka_saja'),
                'integer' => __('form_pengurus.angka_saja'),
                'min' => $minimal >= 1 ? __('form_pengurus.lebih_dari_nol') : __('form_pengurus.tidak_negatif'),
            ]);
    }

    /**
     * Foto atau PDF bukti uang masuk/keluar; disimpan privat di disk local, dibuka lewat tautan bertanda tangan.
     * shortcut: bila service menolak sesudah berkas tersimpan (mis. persetujuan belum ada), berkasnya tertinggal tanpa
     * baris kas di storage/app/private/bukti-kas; tambahkan pembersihan berkala bila folder itu membesar.
     */
    public static function bukti(): FileUpload
    {
        return FileUpload::make('bukti')->label('Bukti (foto atau PDF)')
            ->disk('local')->directory('bukti-kas')->visibility('private')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            // Foto HP sering di atas batas unggah PHP (2 MB bawaan): perkecil di peramban sebelum diunggah. PDF tidak diubah.
            ->imageResizeMode('contain')->imageResizeTargetWidth('1600')->imageResizeTargetHeight('1600')
            // Batas diperiksa pada berkas asli; foto besar dari HP tetap lolos karena diperkecil sebelum diunggah.
            ->maxSize(10240)->required()
            ->helperText('Foto nota, kuitansi, atau bukti transfer. Foto otomatis diperkecil; PDF paling besar 5 MB.');
    }

    public static function tanggalHariIni(string $nama): DatePicker
    {
        return DatePicker::make($nama)->default(today()->toDateString())->required();
    }

    /**
     * Modal konfirmasi sebelum uang dicatat. $ringkasan menerima array isian dan mengembalikan kalimat
     * (mis. "Catat uang keluar Rp 1.250.000 untuk ... pada 5 Des 2026?"); argumen kedua: record baris tabel bila ada. Aksi baru berjalan setelah "Ya, catat".
     */
    public static function konfirmasiUang(MountableAction $aksi, Closure $ringkasan): MountableAction
    {
        return $aksi->requiresConfirmation()
            ->modalHeading(__('form_pengurus.periksa_dulu'))
            ->modalDescription(fn ($livewire) => $ringkasan(self::isianModal($livewire), self::recordModal($livewire)))
            ->modalSubmitActionLabel(__('form_pengurus.ya_catat'))
            ->modalCancelActionLabel(__('form_pengurus.periksa_lagi'));
    }

    /**
     * Langkah modal aksi uang: 1 isi data, 2 "Periksa dulu" berisi ringkasan dari isian yang sudah tersimpan di server.
     * Tombol "Ya, catat" baru muncul di langkah 2, jadi ketukan terakhir tidak bisa menyimpan sebelum nominal terlihat.
     * $ringkasan menerima (array isian, ?record baris tabel).
     *
     * @return array<int, Step>
     */
    public static function langkah(array $isian, Closure $ringkasan): array
    {
        return [
            Step::make(__('form_pengurus.langkah_isi'))->schema($isian)
                // shortcut: pencegat Enter hanya di peramban; panggilan langsung ke aksi (tes Fase 1-4b) tetap menulis tanpa langkah 2. Pengurus berwenang mencatat uang, jadi ini cegah salah pencet, bukan serangan.
                ->extraAttributes(['data-cegah-enter' => '', 'x-on:keydown.enter' => self::ENTER_LANJUT]),
            Step::make(__('form_pengurus.periksa_dulu'))->schema([
                Placeholder::make('ringkasan')->hiddenLabel()->content(fn ($livewire) => new HtmlString(
                    '<p class="text-base font-semibold" data-ringkasan-uang>'.e($ringkasan(self::isianModal($livewire), self::recordModal($livewire))).'</p>'
                )),
            ]),
        ];
    }

    /** Tombol modal untuk aksi ber-langkah: "Ya, catat" (kirim), "Periksa lagi" (kembali). Aksi tanpa langkah dibiarkan. */
    public static function labelLangkah(MountableAction $aksi): MountableAction
    {
        if (! $aksi->isWizard()) {
            return $aksi;
        }

        return $aksi->modalSubmitActionLabel(__('form_pengurus.ya_catat'))
            ->modifyWizardUsing(fn (Wizard $wizard) => $wizard
                ->nextAction(fn ($action) => $action->label(__('form_pengurus.lanjut_periksa')))
                ->previousAction(fn ($action) => $action->label(__('form_pengurus.periksa_lagi'))));
    }

    /** Nilai rupiah dari ketikan mentah ("1.250.000" atau "1250000") ke integer; bukan angka jadi 0. */
    public static function angka(mixed $nilai): int
    {
        $bersih = str_replace('.', '', (string) $nilai);

        return ctype_digit($bersih) ? (int) $bersih : 0;
    }

    /** Tombol "Buat" halaman CreateRecord yang membuka modal konfirmasi dulu; isian divalidasi sebelum modal tampil. */
    public static function aksiBuat(CreateRecord $halaman, Closure $ringkasan): MountableAction
    {
        return self::aksiHalaman($halaman, 'create', __('filament-panels::resources/pages/create-record.form.actions.create.label'), fn () => $halaman->create(), $ringkasan);
    }

    /** Sama untuk "Simpan" halaman EditRecord (koreksi uang). */
    public static function aksiSimpan(EditRecord $halaman, Closure $ringkasan): MountableAction
    {
        return self::aksiHalaman($halaman, 'save', __('filament-panels::resources/pages/edit-record.form.actions.save.label'), fn () => $halaman->save(), $ringkasan);
    }

    private static function aksiHalaman(Page $halaman, string $nama, string $label, Closure $simpan, Closure $ringkasan): MountableAction
    {
        return self::konfirmasiUang(
            Action::make($nama)->label($label)->keyBindings(['mod+s'])
                ->mountUsing(fn () => $halaman->form->validate())
                ->action($simpan),
            $ringkasan,
        );
    }

    /** Isian yang sedang diketik: formulir halaman (aksi form) atau formulir modal aksi. */
    private static function isianModal($livewire): array
    {
        $form = ! empty($livewire->mountedTableActions ?? null) && method_exists($livewire, 'getMountedTableActionForm')
            ? $livewire->getMountedTableActionForm()
            : ($livewire->getMountedActionForm() ?? $livewire->form ?? null);

        return $form?->getRawState() ?? [];
    }

    private static function recordModal($livewire): mixed
    {
        return method_exists($livewire, 'getMountedTableActionRecord') && ! empty($livewire->mountedTableActions ?? null)
            ? $livewire->getMountedTableActionRecord() : null;
    }

    /** "Uang keluar Rp 1.250.000 dicatat untuk 5 Des 2026" dengan tombol "Lihat catatan". */
    public static function notifikasi(string $jenis, int $nominal, mixed $tanggal, ?string $url = null): Notification
    {
        $tgl = Carbon::parse($tanggal)->translatedFormat('j M Y');
        $n = Notification::make()->success()->title("{$jenis} ".Rupiah::format($nominal)." dicatat untuk {$tgl}");
        if ($url) {
            $n->actions([AksiNotifikasi::make('lihat')->label(__('form_pengurus.lihat_catatan'))->url($url)->button()]);
        }

        return $n;
    }

    public static function sukses(string $jenis, int $nominal, mixed $tanggal, ?string $url = null): void
    {
        self::notifikasi($jenis, $nominal, $tanggal, $url)->send();
    }
}
