{{-- Filter periode bersama; butuh $mode, $query, $tglDari, $tglSampai (dari PilihPeriode) dan $rute (prefiks nama rute ekspor). --}}
<div class="flex flex-wrap items-end gap-3 text-sm">
    <div>
        <label class="block font-medium" for="mode">Periode</label>
        <select id="mode" wire:model.live="mode" class="rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700">
            <option value="bulan">Per bulan</option>
            <option value="tahun">Per tahun</option>
            <option value="rentang">Rentang tanggal</option>
        </select>
    </div>
    @if ($mode === 'bulan')
        <div>
            <label class="block font-medium" for="bulan">Bulan</label>
            <select id="bulan" wire:model.live="bulan" class="rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700">
                @foreach (range(1, 12) as $m)
                    <option value="{{ $m }}">{{ \Carbon\Carbon::create(null, $m, 1)->locale('id')->translatedFormat('F') }}</option>
                @endforeach
            </select>
        </div>
    @endif
    @if ($mode !== 'rentang')
        <div>
            <label class="block font-medium" for="tahun">Tahun</label>
            <input id="tahun" type="number" wire:model.live.debounce.500ms="tahun" min="2017" max="2100" class="w-24 rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700">
        </div>
    @else
        <div>
            <label class="block font-medium" for="dari">Dari</label>
            <input id="dari" type="date" wire:model.live="dari" class="rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700">
        </div>
        <div>
            <label class="block font-medium" for="sampai">Sampai</label>
            <input id="sampai" type="date" wire:model.live="sampai" class="rounded-lg border-gray-300 dark:bg-gray-900 dark:border-gray-700">
        </div>
    @endif
    <div class="flex gap-2">
        <x-filament::button tag="a" :href="route($rute.'.excel').'?'.$query" color="success" icon="heroicon-o-table-cells">Excel</x-filament::button>
        <x-filament::button tag="a" :href="route($rute.'.pdf').'?'.$query" color="danger" icon="heroicon-o-document">PDF</x-filament::button>
    </div>
</div>


<p class="text-sm text-gray-500">Periode {{ $tglDari->translatedFormat('j F Y') }} sampai {{ $tglSampai->translatedFormat('j F Y') }}</p>
