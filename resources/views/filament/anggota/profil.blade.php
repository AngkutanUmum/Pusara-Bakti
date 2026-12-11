@php
    $anggota = $this->getAnggota();
    $iuran = $this->getIuranTahunIni();
    $kasus = $this->getKasusBerjalan();
@endphp
<x-filament-panels::page>
    <section class="kartu-anggota">
        {{-- Judul pendek: nama bisa sangat panjang dan sudah tampil di baris pertama. --}}
        <h2 class="judul-kartu">Data keluarga</h2>
        <dl class="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div><dt>Nama kepala keluarga</dt><dd class="break-words font-bold">{{ $anggota->kartuKeluarga->kepala?->nama ?? '-' }}</dd></div>
            <div><dt>Wilayah</dt><dd class="break-words font-bold">{{ $anggota->labelWilayah() }}</dd></div>
            <div><dt>Alamat</dt><dd class="break-words font-bold">{{ $anggota->lokasi()['alamat'] ?: '-' }}</dd></div>
            <div><dt>Status keanggotaan</dt><dd class="font-bold">{{ \App\Filament\Anggota\Resources\KeluargaSayaResource::status($anggota) }}</dd></div>
            <div><dt>Nomor WhatsApp</dt><dd class="font-bold">{{ $anggota->no_wa ?? '-' }}</dd></div>
            <div><dt>Iuran {{ $iuran['tahun'] }}</dt><dd class="font-bold">{{ $iuran['status'] }}</dd></div>
            <div><dt>{{ __('istilah_anggota.layanan_berjalan') }}</dt><dd class="font-bold">{{ $kasus ? $kasus.' kasus berjalan' : 'Tidak ada kasus berjalan' }}</dd></div>
        </dl>
    </section>

    <div class="grid gap-2">
        <p>Ada yang keliru? Ajukan perubahan, atau hubungi pengurus.</p>
        <x-filament::button tag="a" size="xl" :href="\App\Filament\Anggota\Resources\PermintaanSayaResource::getUrl('create')">
            {{ __('istilah_anggota.ajukan_perubahan') }}
        </x-filament::button>
        <x-anggota.hubungi-pengurus />
    </div>
</x-filament-panels::page>
