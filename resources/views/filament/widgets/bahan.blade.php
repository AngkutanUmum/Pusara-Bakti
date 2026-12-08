<x-filament-widgets::widget>
    <x-filament::section heading="Bahan">
        <div class="grid gap-4 md:grid-cols-2 text-sm">
            <div><h4 class="font-medium">Cukup untuk jenazah</h4><ul>
                @foreach (['L' => 'Laki-laki', 'P' => 'Perempuan'] as $k => $label)
                    <li>{{ $label }}:
                        @if ($d['cukup'][$k] === null) <span class="text-gray-500">paket belum diisi</span>
                        @else {{ $d['cukup'][$k] }} jenazah @if ($d['perluRestock'][$k]) <x-filament::badge color="danger" class="inline-flex">Perlu restock (batas {{ $d['batas'] }})</x-filament::badge> @endif
                        @endif
                    </li>
                @endforeach
            </ul></div>
            <div><h4 class="font-medium">Menipis / habis</h4><ul>
                @forelse ($d['menipis'] as $b)@php $sisa = (int) ($stok[$b->id] ?? 0); @endphp<li>{{ $b->nama }}: {{ $sisa }} {{ $b->satuan }} ({{ $sisa <= 0 ? 'habis' : 'menipis' }})</li>@empty<li class="text-gray-500">Semua aman.</li>@endforelse
            </ul></div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
