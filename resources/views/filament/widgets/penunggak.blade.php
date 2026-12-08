<x-filament-widgets::widget>
    <x-filament::section heading="Penunggak Iuran">
        <x-slot name="headerEnd">
            <x-filament::button size="sm" color="gray" wire:click="ekspor">Ekspor Excel</x-filament::button>
        </x-slot>
        <p class="mb-2 text-sm text-gray-500">{{ $penunggak->count() }} anggota aktif menunggak tagihan sebelum {{ $tahun }}. 50 teratas ditampilkan; ekspor memuat semuanya.</p>
        @if ($penunggak->isEmpty())
            <p class="text-sm text-gray-500">Tidak ada penunggak.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-gray-200 dark:border-white/10"><th class="py-1 pr-3">Nama</th><th class="pr-3">Wilayah</th><th class="pr-3 text-right">Tahun</th><th class="pr-3 text-right">Total Sisa</th><th><span class="sr-only">Status</span></th></tr></thead>
                    <tbody>
                        @foreach ($penunggak->take(50) as $r)
                            <tr class="border-b border-gray-100 dark:border-white/5">
                                <td class="py-1 pr-3">{{ $r['anggota']->nama }}</td>
                                <td class="pr-3">{{ $r['wilayah'] }}</td>
                                <td class="pr-3 text-right">{{ $r['tahun'] }}</td>
                                <td class="pr-3 text-right">{{ \App\Support\Rupiah::format($r['sisa']) }}</td>
                                <td>@if ($r['berpotensiHilangHak'])<x-filament::badge color="danger">Berpotensi kehilangan hak</x-filament::badge>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
