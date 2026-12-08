@php
    $tagihan = $this->getTagihanTahunIni();
    $kasus = $this->getKasusBerjalan();
@endphp
<x-filament-panels::page>
    @if ($tagihan)
        <x-anggota.kartu-tagihan :record="$tagihan" />
    @else
        <section class="kartu-anggota">
            <h2 class="judul-kartu">{{ __('istilah_anggota.iuran_tahun', ['tahun' => $this->getTahun()]) }}</h2>
            <p class="mt-2 font-bold">{{ __('istilah_anggota.belum_ada_tagihan') }}</p>
            <p class="mt-1">{{ __('istilah_anggota.belum_ada_tagihan_keterangan') }}</p>
        </section>
    @endif

    <div class="grid gap-2">
        <x-filament::button tag="a" size="xl" :href="\App\Filament\Anggota\Resources\PermintaanSayaResource::getUrl('create')">
            {{ __('istilah_anggota.ajukan_perubahan') }}
        </x-filament::button>
        <p>{{ __('istilah_anggota.ajukan_perubahan_keterangan') }}</p>
    </div>

    @if ($kasus->isNotEmpty())
        <section class="grid gap-3" aria-labelledby="judul-layanan">
            <h2 id="judul-layanan" class="judul-kartu">{{ __('istilah_anggota.layanan_berjalan') }}</h2>
            @foreach ($kasus as $k)
                <x-anggota.kartu-kasus :record="$k" judul="h3" />
            @endforeach
        </section>
    @endif

    <x-anggota.hubungi-pengurus />
</x-filament-panels::page>
