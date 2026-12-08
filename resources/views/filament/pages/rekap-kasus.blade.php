<x-filament-panels::page>
    @php($rp = fn ($n) => \App\Support\Rupiah::format($n))
    @include('filament.pages.partials.filter-periode', ['rute' => 'laporan.kasus'])

    <div class="grid gap-4 md:grid-cols-2">
        <x-laporan.kartu judul="Kasus per jenis almarhum">
            @foreach ($r['jumlah_per_jenis'] as $kunci => $n)
                <x-laporan.baris :label="$jenis[$kunci] ?? $kunci" :nilai="$n" />
            @endforeach
            <x-laporan.baris label="Total" :nilai="array_sum($r['jumlah_per_jenis'])" gaya="total" />
        </x-laporan.kartu>
        <x-laporan.kartu judul="Kasus per wilayah">
            @forelse ($r['per_wilayah'] as $nama => $n)
                <x-laporan.baris :label="$nama" :nilai="$n" />
            @empty
                <tr><td class="py-1 text-gray-500">Tidak ada kasus.</td></tr>
            @endforelse
        </x-laporan.kartu>
    </div>

    <x-laporan.kartu judul="Uang kasus (kas bertanggal dalam periode)">
        <x-laporan.baris label="Uang duka dibayar" :nilai="$rp($r['uang_duka'])" />
        <x-laporan.baris label="Santunan dibayar" :nilai="$rp($r['santunan'])" />
        <x-laporan.baris label="Biaya lapangan" :nilai="$rp($r['biaya_lapangan'])" />
        <x-laporan.baris label="Penerimaan biaya bukan anggota" :nilai="$rp($r['penerimaan_non_anggota'])" />
    </x-laporan.kartu>
</x-filament-panels::page>
