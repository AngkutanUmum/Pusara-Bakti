<x-filament-widgets::widget>
    <x-filament::section heading="Penunggak iuran">
        <x-slot name="headerEnd">
            <x-filament::button size="sm" color="gray" wire:click="ekspor">Ekspor Excel</x-filament::button>
        </x-slot>
        @if ($penunggak->isEmpty())
            <p class="text-sm text-gray-500">Tidak ada tunggakan sebelum {{ $tahun }}.</p>
        @else
            <p class="mb-2 text-sm text-gray-500">{{ $penunggak->count() }} anggota aktif masih punya tunggakan sebelum {{ $tahun }}.@if ($penunggak->count() > 50) Di sini tampil 50 teratas. Berkas ekspor memuat semuanya.@endif</p>
            <div class="overflow-x-auto">
                <div x-data="{ semua: false }">
                <table class="tabel-penunggak w-full text-left text-sm" :class="{ semua }">
                    <thead><tr class="border-b border-gray-200 dark:border-white/10"><th class="py-1 pr-3">Nama</th><th class="pr-3">Wilayah</th><th class="pr-3 text-right">Tahun</th><th class="pr-3 text-right">Total sisa</th><th><span class="sr-only">Status</span></th></tr></thead>
                    <tbody>
                        @foreach ($penunggak->take(50) as $r)
                            <tr class="border-b border-gray-100 dark:border-white/5">
                                <td class="pn-nama py-1 pr-3">{{ $r['anggota']->nama }}</td>
                                <td class="pn-wilayah pr-3">{{ $r['wilayah'] }}</td>
                                <td class="pn-tahun pr-3 text-right">{{ $r['tahun'] }}</td>
                                <td class="pn-sisa pr-3 text-right">{{ \App\Support\Rupiah::format($r['sisa']) }}</td>
                                <td class="pn-status">@if ($r['berpotensiHilangHak'])<x-filament::badge color="danger">Berpotensi kehilangan hak</x-filament::badge>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($penunggak->count() > 5)
                    <x-filament::button x-show="! semua" x-on:click="semua = true" color="gray" class="hanya-hp mt-3 w-full">Tampilkan semua ({{ min($penunggak->count(), 50) }})</x-filament::button>
                @endif
            </div>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
