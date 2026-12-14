<x-filament-widgets::widget class="ringkasan-pc">
    <x-filament::section heading="Ambulans">
        @if ($d['status'] === 'tidak_terdaftar')
            <p class="text-sm text-gray-500">Aset ambulans belum terdaftar di inventaris.</p>
        @else
            <p class="mb-3">Status sekarang:
                <x-filament::badge :color="$d['status'] === 'dipakai' ? 'warning' : 'success'" class="inline-flex">{{ $d['status'] === 'dipakai' ? 'Dipakai' : 'Tersedia' }}</x-filament::badge>
                @if ($d['kasusNomor']) <span class="text-sm">(Kasus {{ $d['kasusNomor'] }})</span> @endif
            </p>
            <h4 class="font-medium">10 pemakaian terakhir</h4>
            <ul class="mb-3 text-sm">
                @forelse ($d['riwayat'] as $p)
                    <li>{{ $p->tanggal_mulai->translatedFormat('j M Y') }}{{ $p->tanggal_kembali ? ' sampai '.$p->tanggal_kembali->translatedFormat('j M Y') : ' (berjalan)' }}: {{ $p->pemakai }}, {{ $p->keperluan }}{{ $p->kasus ? ' (Kasus '.$p->kasus->nomor.')' : '' }}</li>
                @empty
                    <li class="text-gray-500">Belum ada pemakaian.</li>
                @endforelse
            </ul>
            <h4 class="font-medium">Jadwal mendatang</h4>
            <ul class="text-sm">
                @forelse ($d['jadwal'] as $p)
                    <li>{{ $p->tanggal_mulai->translatedFormat('j M Y') }}: {{ $p->pemakai }}, {{ $p->keperluan }}</li>
                @empty
                    <li class="text-gray-500">Tidak ada jadwal.</li>
                @endforelse
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
