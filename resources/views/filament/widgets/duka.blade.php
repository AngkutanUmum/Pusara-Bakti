<x-filament-widgets::widget>
    <x-filament::section heading="Kasus duka">
        <div class="grid gap-4 md:grid-cols-2 text-sm">
            <div><h4 class="font-medium">Kasus berjalan</h4><ul>
                @forelse ($d['berjalan'] as $k)<li>{{ $k->nomor }} {{ $k->nama_almarhum }}: {{ ucfirst($k->status->value) }}</li>@empty<li class="text-gray-500">Tidak ada.</li>@endforelse
            </ul></div>
            <div><h4 class="font-medium">Kasus 30 hari terakhir</h4><ul>
                @forelse ($d['baru'] as $k)<li>{{ $k->tanggal_lapor->translatedFormat('j M Y') }}: {{ $k->nomor }} {{ $k->nama_almarhum }}</li>@empty<li class="text-gray-500">Tidak ada.</li>@endforelse
            </ul></div>
            <div><h4 class="font-medium">Uang duka belum dibayar</h4>
                <p>{{ $d['uangDukaBelum']['jumlah'] }} kasus, {{ \App\Support\Rupiah::format($d['uangDukaBelum']['total']) }}</p></div>
            <div><h4 class="font-medium">Santunan belum dibayar</h4>
                <p>{{ $d['santunanBelum']['jumlah'] }} kasus, {{ \App\Support\Rupiah::format($d['santunanBelum']['total']) }}</p></div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
