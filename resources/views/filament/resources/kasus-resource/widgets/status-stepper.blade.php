<x-filament-widgets::widget>
    <x-filament::section>
        {{-- HP: daftar tegak (label tidak bertumpuk/terpotong); layar lebar: berjajar. --}}
        <ol class="grid w-full gap-2 sm:flex sm:items-start sm:justify-between sm:gap-1">
            @foreach ($langkah as $l)
                <li class="flex items-center gap-3 sm:min-w-0 sm:flex-1 sm:flex-col sm:gap-1 sm:text-center" @if ($l['sekarang']) aria-current="step" @endif>
                    <span @class([
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                        'bg-primary-600 text-white' => $l['selesai'] || $l['sekarang'],
                        'ring-2 ring-primary-300' => $l['sekarang'],
                        'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300' => ! $l['selesai'] && ! $l['sekarang'],
                    ])>{{ $l['selesai'] ? "\u{2713}" : $l['nomor'] }}</span>
                    <span @class(['text-sm break-words', 'font-semibold' => $l['sekarang']])>{{ $l['label'] }}</span>
                </li>
            @endforeach
        </ol>
    </x-filament::section>
</x-filament-widgets::widget>
