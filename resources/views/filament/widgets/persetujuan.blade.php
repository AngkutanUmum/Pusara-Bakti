<x-filament-widgets::widget>
    <x-filament::section :heading="$pimpinan ? 'Persetujuan Menunggu' : 'Pengajuan Saya'">
        @forelse ($daftar as $baris)
            @php $p = $baris['p']; @endphp
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 py-2 last:border-0 dark:border-white/10">
                <div>
                    <div class="font-medium">{{ $p->jenis->label() }} - {{ \App\Support\Rupiah::format($p->jumlah) }}</div>
                    <div class="text-sm text-gray-500">{{ $p->uraian }} ({{ $baris['untuk'] }}) &middot; {{ $p->pemohon?->name }} &middot; {{ $p->diajukan_pada?->translatedFormat('j M Y H:i') }}</div>
                </div>
                @if ($pimpinan)
                    <div class="flex gap-2">
                        {{ ($this->setujuiAction)(['id' => $p->id])->extraAttributes(['class' => 'kp-tombol']) }}
                        {{ ($this->tolakAction)(['id' => $p->id])->outlined()->extraAttributes(['class' => 'kp-tombol']) }}
                    </div>
                @else
                    <x-filament::badge :color="$p->status->warna()">{{ $p->status->label() }}</x-filament::badge>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">{{ $pimpinan ? 'Tidak ada pengajuan yang menunggu.' : 'Belum ada pengajuan.' }}</p>
        @endforelse
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-widgets::widget>
