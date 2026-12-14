<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\MenuPengurus;
use App\Filament\Resources\ImportIssueResource\Pages\ListImportIssues;
use App\Models\ImportIssue;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ImportIssueResource extends Resource
{
    use MenuPengurus;

    protected static string $kunciMenu = 'masalah_impor';

    protected static ?string $model = ImportIssue::class;

    protected static ?string $modelLabel = 'isu impor';

    protected static ?string $pluralModelLabel = 'Isu impor';

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('sheet')->label('Sheet')->sortable()->searchable(),
                TextColumn::make('baris')->label('Baris')->sortable()->placeholder('-'),
                TextColumn::make('jenis')->label('Jenis')->badge()->sortable(),
                TextColumn::make('pesan')->label('Pesan')->wrap()->searchable(),
                IconColumn::make('selesai')->label('Selesai')->boolean(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')
                    ->options(fn () => ImportIssue::query()->distinct()->orderBy('jenis')->pluck('jenis', 'jenis')->all()),
                SelectFilter::make('sheet')->label('Sheet')
                    ->options(fn () => ImportIssue::query()->distinct()->orderBy('sheet')->pluck('sheet', 'sheet')->all()),
                TernaryFilter::make('selesai')->label('Selesai'),
            ])
            ->actions([
                Action::make('tandaiSelesai')->label('Tandai selesai')->icon('heroicon-o-check')
                    ->visible(fn (ImportIssue $record) => ! $record->selesai && auth()->user()?->can('update', $record))
                    ->action(fn (ImportIssue $record) => $record->update(['selesai' => true])),
            ])
            ->bulkActions([
                BulkAction::make('tandaiSelesaiMassal')->label('Tandai selesai')->icon('heroicon-o-check')
                    ->visible(fn () => (bool) auth()->user()?->bisaKelolaKas())
                    ->action(fn (Collection $records) => $records->each->update(['selesai' => true]))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListImportIssues::route('/')];
    }
}
