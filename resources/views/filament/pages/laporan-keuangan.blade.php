<x-filament-panels::page>
    @php($rp = fn ($n) => \App\Support\Rupiah::format($n))
    @include('filament.pages.partials.filter-periode', ['rute' => 'laporan.keuangan'])

    <div class="grid gap-4 md:grid-cols-2">
        @foreach ([['Pemasukan', $r['pemasukan'], $r['total_masuk']], ['Pengeluaran', $r['pengeluaran'], $r['total_keluar']]] as [$judul, $data, $total])
            <x-laporan.kartu :judul="$judul.' per kategori'">
                @forelse ($data as $nama => $jumlah)
                    <x-laporan.baris :label="$nama" :nilai="$rp($jumlah)" />
                @empty
                    <tr><td class="py-1 text-gray-500">Tidak ada.</td></tr>
                @endforelse
                <x-laporan.baris label="Total" :nilai="$rp($total)" gaya="total" />
            </x-laporan.kartu>
        @endforeach
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <x-laporan.kartu judul="Saldo">
            <x-laporan.baris label="Saldo awal" :nilai="$rp($r['saldo_awal'])" />
            <x-laporan.baris label="Saldo akhir" :nilai="$rp($r['saldo_akhir'])" />
            @foreach ($akun as $nama => $saldo)
                <x-laporan.baris :label="\App\Filament\Resources\KasTransaksiResource::labelAkun($nama)" :nilai="$rp($saldo)" gaya="sub" />
            @endforeach
        </x-laporan.kartu>
        <x-laporan.kartu judul="Titipan Infaq Yayasan">
            <x-laporan.baris label="Diterima (kumulatif)" :nilai="$rp($r['titipan_yayasan']['diterima'])" />
            <x-laporan.baris label="Disetor (kumulatif)" :nilai="$rp($r['titipan_yayasan']['disetor'])" />
            <x-laporan.baris label="Sisa titipan" :nilai="$rp($r['titipan_yayasan']['sisa'])" gaya="tebal" />
            <x-laporan.baris label="Saldo bersih Pusara Bakti" :nilai="$rp($r['saldo_bersih_pb'])" gaya="total" />
        </x-laporan.kartu>
    </div>
</x-filament-panels::page>
