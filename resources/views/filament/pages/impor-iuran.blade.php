<x-filament-panels::page>
    <x-filament::section heading="Aturan berkas">
        <p class="text-base">Berkas Excel (.xlsx), paling besar 2 MB dan paling banyak 2.000 baris. Judul kolom boleh ada di baris mana saja, asal memuat kata kunci berikut.</p>
        <ul class="mt-3 list-disc space-y-1 pl-6 text-base">
            <li>Wajib: {{ implode(', ', \App\Import\ImporIuran::KATA_KUNCI_WAJIB) }}</li>
            <li>Boleh ada: {{ implode(', ', \App\Import\ImporIuran::KATA_KUNCI_OPSIONAL) }}</li>
        </ul>
        <p class="mt-3 text-base">Kalau kolom Infaq Yayasan dan Infaq PB kosong, pembagiannya dihitung otomatis dari tarif terbaru. Kalau hanya satu yang diisi, kolom yang kosong dihitung 0.</p>
        <div class="mt-4">
            <x-filament::button type="button" color="gray" wire:click="unduhTemplate">Unduh contoh berkas</x-filament::button>
        </div>
    </x-filament::section>

    <form wire:submit="periksa" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" size="xl">Periksa berkas</x-filament::button>
            <x-filament::button type="button" size="xl" color="success" wire:click="impor" :disabled="! $this->bisaImpor()">Impor</x-filament::button>
        </div>
    </form>

    @if ($hasil)
        <x-filament::section heading="Hasil pemeriksaan">
            @if (! empty($hasil['peringatan']))
                <p class="text-base font-semibold">Perhatian:</p>
                <ul class="mb-4 list-disc pl-6 text-base">@foreach ($hasil['peringatan'] as $s)<li>{{ $s }}</li>@endforeach</ul>
            @endif
            @if ($hasil['galat'])
                <p class="text-base font-semibold text-danger-600">Ada masalah di berkas, jadi belum ada yang dicatat. Perbaiki berkasnya, lalu periksa lagi.</p>
                <ul class="mt-3 list-disc space-y-1 pl-6 text-base">
                    @foreach ($hasil['galat'] as $g)
                        <li>{{ $g }}</li>
                    @endforeach
                </ul>
            @else
                <p class="text-base font-semibold">{{ $hasil['jumlah'] }} pembayaran, total {{ \App\Support\Rupiah::format($hasil['total']) }}.</p>
                <ul class="mt-3 list-disc space-y-1 pl-6 text-base">
                    @foreach ($hasil['perTahun'] as $tahun => $n)
                        <li>Tahun {{ $tahun }}: {{ $n }} pembayaran</li>
                    @endforeach
                    @foreach ($hasil['perAkun'] as $akun => $n)
                        <li>Akun {{ strtoupper($akun) }}: {{ $n }} pembayaran</li>
                    @endforeach
                </ul>
                @if ($hasil['nonAktif'])
                    <p class="mt-4 text-base font-semibold">Anggota tidak aktif (tetap dicatat):</p>
                    <ul class="list-disc pl-6 text-base">@foreach ($hasil['nonAktif'] as $s)<li>{{ $s }}</li>@endforeach</ul>
                @endif
                @if ($hasil['lebihBayar'])
                    <p class="mt-4 text-base font-semibold">Pembayaran melebihi tagihan (tetap dicatat):</p>
                    <ul class="list-disc pl-6 text-base">@foreach ($hasil['lebihBayar'] as $s)<li>{{ $s }}</li>@endforeach</ul>
                @endif
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
