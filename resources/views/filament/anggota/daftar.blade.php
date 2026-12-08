<x-filament-panels::page.simple>
    @if ($selesai)
        <div class="space-y-4" role="status">
            <h2 class="text-xl font-semibold">Menunggu persetujuan</h2>
            <p>Pendaftaran Anda sudah kami terima.</p>
            <p class="font-medium">Langkah berikutnya:</p>
            <ol class="list-decimal space-y-1 pl-6">
                <li>Pengurus mencocokkan data Anda lewat WhatsApp.</li>
                <li>Setelah cocok, akun Anda diaktifkan.</li>
                <li>Kembali ke halaman masuk dan masuk dengan sandi Anda.</li>
            </ol>
            <x-anggota.hubungi-pengurus pesan="Assalamualaikum, saya baru mendaftar akun Pusara Bakti dan menunggu persetujuan." />
            <x-filament::link :href="filament()->getLoginUrl()">Kembali ke halaman masuk</x-filament::link>
        </div>
    @else
        <x-slot name="subheading">
            Sudah punya akun? {{ $this->loginAction }}
        </x-slot>

        <x-filament-panels::form id="form" wire:submit="register">
            {{ $this->form }}

            <x-filament-panels::form.actions :actions="$this->getCachedFormActions()" :full-width="$this->hasFullWidthFormActions()" />
        </x-filament-panels::form>
    @endif
</x-filament-panels::page.simple>
