<x-filament-widgets::widget class="ringkasan-pc">
    <x-filament::section heading="Bahan menipis / habis">
        {{-- Peringatan stok hanya dari bahan.stok_minimum. --}}
        <ul class="text-sm">
            @forelse ($d['menipis'] as $b)@php $sisa = (int) ($stok[$b->id] ?? 0); @endphp<li>{{ $b->nama }}: {{ $sisa }} {{ $b->satuan }} ({{ $sisa <= 0 ? 'habis' : 'menipis' }})</li>@empty<li class="text-gray-500">Semua aman.</li>@endforelse
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
