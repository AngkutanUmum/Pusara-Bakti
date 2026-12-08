<x-filament-panels::page>
    @if ($terkirim)
        <section class="kartu-anggota grid gap-4" role="status">
            <p class="status-anggota" data-status="lunas">
                <span class="shrink-0" aria-hidden="true"><x-filament::icon icon="heroicon-o-check-circle" class="h-7 w-7" /></span>
                <span>{{ __('istilah_anggota.terkirim') }}</span>
            </p>
            <x-filament::button tag="a" size="xl" :href="\App\Filament\Anggota\Resources\PermintaanSayaResource::getUrl('index')">
                {{ __('istilah_anggota.lihat_permintaan') }}
            </x-filament::button>
            <x-filament::link :href="filament()->getHomeUrl()">{{ __('istilah_anggota.kembali_beranda') }}</x-filament::link>
        </section>
    @elseif ($this->sudahBatas())
        <section class="kartu-anggota grid gap-4" role="status">
            <p class="status-anggota" data-status="belum">
                <span class="shrink-0" aria-hidden="true"><x-filament::icon icon="heroicon-o-clock" class="h-7 w-7" /></span>
                <span>{{ __('istilah_anggota.batas_menunggu', ['jumlah' => \App\Services\PermintaanPerubahanService::MAKS_MENUNGGU]) }}</span>
            </p>
            <x-filament::button tag="a" size="xl" :href="\App\Filament\Anggota\Resources\PermintaanSayaResource::getUrl('index')">
                {{ __('istilah_anggota.lihat_permintaan') }}
            </x-filament::button>
            <x-anggota.hubungi-pengurus />
        </section>
    @else
        <x-filament-panels::form id="form" wire:submit="create">
            {{ $this->form }}
        </x-filament-panels::form>
    @endif
</x-filament-panels::page>
