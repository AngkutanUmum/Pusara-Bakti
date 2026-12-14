<?php

namespace App\Filament\Support;

use App\Models\KasTransaksi;
use App\Support\NomorWa;
use App\Support\Rupiah;
use BackedEnum;
use Closure;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Kolom, filter, dan pengaturan tabel bersama panel pengurus (lihat "Tugas 4" di docs/design/staff-DESIGN.md). */
class TabelPengurus
{
    /** `Rp 1.250.000`, rata kanan (angka tabular dari tema). */
    /**
     * Tautan "Lihat" (kolom Bukti) lewat rute yang mewajibkan login pengurus; kosong bila tanpa bukti.
     * $kas: baris kas pemilik bukti untuk record lain (mis. baris kas lain); bawaan record itu sendiri.
     */
    public static function bukti(?Closure $kas = null): TextColumn
    {
        $baris = fn ($record): ?KasTransaksi => $kas ? $kas($record) : $record;

        return TextColumn::make('bukti')->label('Bukti')
            ->state(fn ($record) => $baris($record)?->bukti)
            ->formatStateUsing(fn (?string $state) => filled($state) ? 'Lihat' : null)
            ->url(fn ($record) => filled($baris($record)?->bukti) ? route('bukti-kas', $baris($record)) : null, true);
    }

    public static function rupiah(string $nama): TextColumn
    {
        return self::angka(TextColumn::make($nama)->alignEnd()->formatStateUsing(fn ($state) => Rupiah::format($state)));
    }

    /** Nominal uang: di kartu HP tampil tebal di kanan atas, sebaris dengan judul kartu. */
    public static function angka(TextColumn $kolom): TextColumn
    {
        return $kolom->extraCellAttributes(['class' => 'sel-angka'], merge: true);
    }

    /** Lencana berteks. $peta: kunci => [teks, warna]. Kunci tak dikenal tampil apa adanya, abu-abu. */
    public static function status(string $nama, array $peta): TextColumn
    {
        $kunci = fn ($s): string => (string) ($s instanceof BackedEnum ? $s->value : $s);

        return TextColumn::make($nama)->badge()
            ->formatStateUsing(fn ($state) => $peta[$kunci($state)][0] ?? $kunci($state))
            ->color(fn ($state) => $peta[$kunci($state)][1] ?? 'gray');
    }

    /** `5 Des 2026`. */
    public static function tanggal(string $nama): TextColumn
    {
        return TextColumn::make($nama)->date('j M Y');
    }

    /** Nama panjang / emoji membungkus di dalam sel, tidak melebarkan tabel. */
    public static function nama(string $nama): TextColumn
    {
        return TextColumn::make($nama)->wrap()->extraAttributes(['class' => 'break-words']);
    }

    /** Kolom sekunder: disembunyikan bawaan, dan tak tampil di bawah 768px. */
    public static function sekunder(Column $kolom): Column
    {
        return $kolom->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md');
    }

    /**
     * Pencarian nomor WA: `0812-3456-789`, `+62 812…`, `62812…` dicocokkan dengan bentuk tersimpan `+62…`.
     * Pencarian Filament memecah kata di spasi, jadi potongan angka ikut dicocokkan sebagian.
     */
    public static function cariNomorWa(TextColumn $kolom): TextColumn
    {
        return $kolom->searchable(query: function (Builder $query, string $search) use ($kolom): Builder {
            $digit = preg_replace('/\D+/', '', $search);
            // Kolom relasi (mis. anggota.no_wa di daftar akun) dicari lewat relasinya.
            $cocok = function (string $pola) use ($query, $kolom): Builder {
                $relasi = str_contains($kolom->getName(), '.') ? strstr($kolom->getName(), '.', true) : null;

                return $relasi
                    ? $query->orWhereHas($relasi, fn (Builder $q) => $q->where($q->getModel()->qualifyColumn('no_wa'), 'like', $pola))
                    : $query->orWhere($query->getModel()->qualifyColumn('no_wa'), 'like', $pola);
            };
            if ($digit === '' || preg_match('/[^\d\s+().-]/', $search)) {
                return $cocok("%{$search}%");
            }
            $cari = NomorWa::normalisasi($search) ?? match (true) {
                str_starts_with($digit, '0') => '+62'.substr($digit, 1),
                str_starts_with($digit, '62') => '+'.$digit,
                default => $digit,
            };

            return $cocok("%{$cari}%");
        });
    }

    /** Filter tahun dari nilai yang ada di data. $tanggal: kolom berisi tanggal (ambil tahunnya) atau angka tahun. */
    public static function filterTahun(string $nama, string $kolom, string $model, string $label = 'Tahun', bool $tanggal = false): SelectFilter
    {
        return SelectFilter::make($nama)->label($label)
            ->options(fn () => $model::query()->whereNotNull($kolom)->distinct()->pluck($kolom)
                ->map(fn ($v) => $tanggal ? (int) substr((string) $v, 0, 4) : (int) $v)
                ->unique()->sortDesc()->mapWithKeys(fn ($t) => [$t => (string) $t])->all())
            ->query(fn (Builder $query, array $data) => ($data['value'] ?? null) === null || $data['value'] === ''
                ? $query
                : ($tanggal ? $query->whereYear($kolom, (int) $data['value']) : $query->where($kolom, (int) $data['value'])));
    }

    /** Pengaturan tabel yang sama di semua daftar. */
    /** Ubah/Lihat/Hapus baris: di HP disembunyikan karena kartu sudah membuka catatannya, dan Hapus ada di halaman ubah. */
    public static function aksiDesktop(Action $aksi): Action
    {
        return $aksi->extraAttributes(['class' => 'sembunyi-di-hp'], merge: true);
    }

    public static function bawaan(Table $t): Table
    {
        // deferLoading() sengaja tidak dipakai: tes Livewire Fase 1-4b akan perlu loadTable(); halaman sudah dibatasi paginasi.
        return $t
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->persistFiltersInSession()
            ->persistSearchInSession()
            // Ikon corong tanpa teks sulit dikenali pengguna 40+: tombol berlabel.
            ->filtersTriggerAction(fn (Action $action) => $action->button()->label('Saring'))
            ->emptyStateHeading(__('kolom_pengurus.kosong_judul'))
            ->emptyStateDescription(fn () => self::bisaTambah($t) ? __('kolom_pengurus.kosong_dengan_tambah') : __('kolom_pengurus.kosong_tanpa_tambah'))
            ->emptyStateActions([
                Action::make('tambah')->label(__('kolom_pengurus.tambah'))->icon('heroicon-o-plus')
                    ->visible(fn () => self::bisaTambah($t))
                    ->url(fn () => self::resource($t)::getUrl('create')),
            ]);
    }

    private static function resource(Table $t): string
    {
        return $t->getLivewire()::getResource();
    }

    private static function bisaTambah(Table $t): bool
    {
        $livewire = $t->getLivewire();
        if (! method_exists($livewire, 'getResource')) {
            return false;
        }
        $resource = $livewire::getResource();

        return $resource::hasPage('create') && $resource::canCreate();
    }
}
