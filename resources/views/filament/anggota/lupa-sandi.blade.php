<x-filament-panels::page.simple>
    <x-slot name="subheading">
        <x-filament::link :href="filament()->getLoginUrl()">Kembali ke halaman masuk</x-filament::link>
    </x-slot>

    <x-filament-panels::form id="form" wire:submit="kirim">
        {{ $this->form }}

        <x-filament-panels::form.actions
            :actions="$this->getCachedFormActions()"
            :full-width="$this->hasFullWidthFormActions()"
        />
    </x-filament-panels::form>

    <x-anggota.hubungi-pengurus pesan="Assalamualaikum, saya lupa sandi akun Pusara Bakti." />
</x-filament-panels::page.simple>
