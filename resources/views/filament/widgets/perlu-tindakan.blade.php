<x-filament-widgets::widget>
    <x-filament::section heading="Daftar yang harus di follow-up">
        <p class="hanya-hp pt-redup mb-3">Di HP, Beranda hanya menampilkan yang perlu ditindaklanjuti. Saldo, iuran, dan inventaris ada di menu atau di Beranda versi komputer.</p>
        @if ($pimpinan)
            @forelse ($antrean as $baris)
                @php $p = $baris['p']; @endphp
                <div class="pt-kartu">
                    <div class="pt-kartu-isi">
                        <div class="pt-nominal">{{ \App\Support\Rupiah::format($p->jumlah) }}</div>
                        <div class="font-medium">{{ $p->jenis->label() }}: {{ $p->uraian }}</div>
                        <div class="pt-redup">{{ $baris['untuk'] !== '-' ? $baris['untuk'].', diajukan' : 'Diajukan' }} {{ $p->pemohon?->name }}, {{ $p->diajukan_pada?->translatedFormat('j M Y H:i') }}</div>
                    </div>
                    <div class="pt-aksi">
                        {{ ($this->setujuiAction)(['id' => $p->id])->extraAttributes(['class' => 'kp-tombol']) }}
                        {{ ($this->tolakAction)(['id' => $p->id])->outlined()->extraAttributes(['class' => 'kp-tombol']) }}
                    </div>
                </div>
            @empty
                <p class="pt-kosong">Tidak ada yang perlu dikerjakan sekarang.</p>
            @endforelse
        @else
            @if ($tugas->isEmpty())
                <p class="pt-kosong">Tidak ada yang perlu dikerjakan sekarang.</p>
            @else
                <ol class="pt-daftar">
                    @foreach ($tugas as $t)
                        <li><a href="{{ $t['url'] }}" class="pt-baris">
                            <span class="pt-angka">{{ $t['n'] }}</span>
                            <span>{{ $t['teks'] }}</span>
                        </a></li>
                    @endforeach
                </ol>
            @endif
        @endif
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-widgets::widget>
