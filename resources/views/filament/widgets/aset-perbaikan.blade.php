<x-filament-widgets::widget class="ringkasan-pc">
    <x-filament::section heading="Aset & perbaikan">
        <div class="grid gap-4 md:grid-cols-2 text-sm">
            <div><h4 class="font-medium">Aset rusak</h4><ul>
                @forelse ($d['rusak'] as $a)<li>{{ $a->nama }}: {{ $a->jumlah_rusak }} dari {{ $a->jumlah }}</li>@empty<li class="text-gray-500">Tidak ada aset rusak.</li>@endforelse
            </ul></div>
            <div><h4 class="font-medium">Sedang dipinjam</h4><ul>
                @forelse ($d['dipinjam'] as $p)<li>{{ $p->aset?->nama }} x{{ $p->jumlah }}: {{ $p->pemakai }} sejak {{ $p->tanggal_mulai->translatedFormat('j M Y') }}</li>@empty<li class="text-gray-500">Tidak ada.</li>@endforelse
            </ul></div>
            <div><h4 class="font-medium">Perbaikan direncanakan / dikerjakan</h4><ul>
                @forelse ($d['perbaikanAktif'] as $p)<li>{{ $p->aset?->nama }}: {{ $p->uraian }} ({{ ucfirst($p->status->value) }})</li>@empty<li class="text-gray-500">Tidak ada.</li>@endforelse
            </ul></div>
            <div><h4 class="font-medium">10 perbaikan selesai terakhir</h4><ul>
                @forelse ($d['selesai'] as $p)<li>{{ $p->tanggal->translatedFormat('j M Y') }}: {{ $p->aset?->nama }}, {{ $p->uraian }}</li>@empty<li class="text-gray-500">Belum ada.</li>@endforelse
            </ul></div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
