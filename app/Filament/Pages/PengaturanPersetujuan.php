<?php

namespace App\Filament\Pages;

use App\Enums\JenisPersetujuan;
use App\Exceptions\PersetujuanException;
use App\Filament\Concerns\MenuPengurus;
use App\Models\PengaturanPersetujuan as Pengaturan;
use App\Services\PersetujuanService;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Admin mengatur jenis mana yang wajib persetujuan dan batas nominalnya. Perubahan diaudit (model auditable). */
class PengaturanPersetujuan extends Page implements HasForms
{
    use InteractsWithForms;
    use MenuPengurus;

    protected static string $kunciMenu = 'pengaturan_persetujuan';

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $title = 'Pengaturan Persetujuan';

    protected static ?string $slug = 'pengaturan-persetujuan';

    protected static string $view = 'filament.pages.pengaturan-persetujuan';

    /** @var array<string, array{wajib: bool, batas_nominal: int|string|null}> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->bisaKelolaKas() ?? false;
    }

    public function mount(): void
    {
        $ada = Pengaturan::all()->keyBy(fn (Pengaturan $p) => $p->jenis->value);
        $isi = [];
        foreach (JenisPersetujuan::cases() as $j) {
            $isi[$j->value] = [
                'wajib' => $j->selaluWajib() || ($ada[$j->value]->wajib ?? true),
                'batas_nominal' => $ada[$j->value]->batas_nominal ?? 0,
            ];
        }
        $this->form->fill($isi);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema(collect(JenisPersetujuan::cases())->map(fn (JenisPersetujuan $j) => Section::make($j->label())
            ->description($j->selaluWajib() ? 'Selalu wajib persetujuan Pimpinan (tidak dapat dimatikan).' : 'Persetujuan dibutuhkan bila jumlah melebihi batas nominal.')
            ->schema([Grid::make(2)->schema([
                Toggle::make("{$j->value}.wajib")->label('Wajib persetujuan')
                    ->disabled($j->selaluWajib())->dehydrated(! $j->selaluWajib()),
                TextInput::make("{$j->value}.batas_nominal")->label('Batas nominal (Rp)')
                    ->integer()->minValue(0)->required()
                    ->helperText('0 = setiap jumlah butuh persetujuan.')
                    ->visible(! $j->selaluWajib()),
            ])]))->all());
    }

    public function simpan(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        $svc = app(PersetujuanService::class);

        try {
            foreach (JenisPersetujuan::cases() as $j) {
                if ($j->selaluWajib()) {
                    continue; // dikunci wajib di service; tidak ada yang bisa diubah.
                }
                $baris = $data[$j->value] ?? [];
                $svc->ubahPengaturan($j, (bool) ($baris['wajib'] ?? true), (int) ($baris['batas_nominal'] ?? 0), auth()->user());
            }
        } catch (PersetujuanException $e) {
            Notification::make()->danger()->title('Pengaturan tidak tersimpan')->body($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Pengaturan persetujuan disimpan')->send();
    }
}
