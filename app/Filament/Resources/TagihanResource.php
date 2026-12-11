<?php

namespace App\Filament\Resources;

use App\Filament\Anggota\Resources\TagihanSayaResource;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\TagihanResource\Pages;
use App\Filament\Support\TabelPengurus;
use App\Models\Anggota;
use App\Models\Tagihan;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TagihanResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'tagihan';

    protected static ?string $model = Tagihan::class;

    protected static ?string $modelLabel = 'Tagihan';

    protected static ?string $pluralModelLabel = 'Tagihan';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $terbayarSql = '(select coalesce(sum(k.masuk), 0) from kas_transaksi k where k.tagihan_id = tagihan.id and k.deleted_at is null)';
        $nominalSql = '(select tr.nominal from tarif_iuran tr where tr.tahun = tagihan.tahun)';

        return TabelPengurus::bawaan($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('anggota.kartuKeluarga.kepala')->denganTerbayar())
            ->columns([
                TabelPengurus::nama('anggota.nama')->label('Anggota')->searchable()->sortable(),
                TabelPengurus::sekunder(TextColumn::make('kepala')->label('Kepala KK')->state(fn (Tagihan $r) => $r->anggota->kartuKeluarga?->kepala?->nama)),
                TabelPengurus::sekunder(TextColumn::make('wilayah')->label('Wilayah')
                    ->state(fn (Tagihan $record) => $record->anggota->labelWilayah())),
                TextColumn::make('tahun')->label('Tahun')->sortable(),
                TabelPengurus::rupiah('nominal')->label('Tagihan')->state(fn (Tagihan $r) => $r->nominal()),
                TabelPengurus::rupiah('terbayar')->label('Terbayar')->state(fn (Tagihan $r) => $r->terbayar()),
                TabelPengurus::rupiah('sisa')->label('Sisa')->state(fn (Tagihan $r) => $r->sisa()),
                TabelPengurus::status('status_bayar', ['lunas' => ['Lunas', 'success'], 'sebagian' => ['Sebagian', 'warning'], 'belum' => ['Belum lunas', 'danger']])
                    ->label('Status')->state(fn (Tagihan $r) => TagihanSayaResource::statusKartu($r)),
                TextColumn::make('pemutihan')->label('Keterangan')->badge()->color('warning')
                    ->state(fn (Tagihan $r) => $r->diputihkan() ? 'Diputihkan' : null),
            ])
            ->filters([
                SelectFilter::make('tahun')->label('Tahun')
                    ->options(fn () => Tagihan::query()->distinct()->orderByDesc('tahun')->pluck('tahun', 'tahun')->all()),
                Filter::make('lunas')->label('Sudah lunas')->toggle()
                    ->query(fn (Builder $query) => $query->whereRaw("(tagihan.diputihkan_pada is not null or {$terbayarSql} >= {$nominalSql})")),
                Filter::make('belum_lunas')->label('Belum lunas')->toggle()
                    ->query(fn (Builder $query) => $query->whereRaw("(tagihan.diputihkan_pada is null and {$terbayarSql} < {$nominalSql})")),
                SelectFilter::make('kawasan')->label('Kawasan')
                    ->options(fn () => Anggota::daftarKawasan())
                    ->query(fn (Builder $query, array $data) => $data['value']
                        ? $query->whereHas('anggota', fn ($a) => $a->where('kawasan', $data['value']))
                        : $query),
            ])
            ->defaultSort('tahun', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTagihan::route('/')];
    }
}
