<x-filament-panels::page>
    @if (auth('anggota')->user()?->wajib_ganti_sandi)
        <x-filament::section>
            Sandi Anda dibuat oleh pengurus. Ganti dengan sandi milik Anda sendiri sebelum melanjutkan.
        </x-filament::section>
    @endif

    <x-filament-panels::form id="form" wire:submit="simpan">
        {{ $this->form }}

        <x-filament-panels::form.actions :actions="$this->getCachedFormActions()" />
    </x-filament-panels::form>
</x-filament-panels::page>
