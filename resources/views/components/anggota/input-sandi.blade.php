@props(['name', 'label', 'autocomplete' => 'current-password', 'error' => null])
{{-- Tombol berupa kata tetap (bukan ikon mata); aria-pressed membawa keadaannya agar pembaca layar tidak membaca dua kali. Type diganti lewat Alpine; autocomplete tetap pada input. --}}
<div x-data="{ lihat: false }" class="space-y-2">
    <label for="{{ $name }}" class="block font-medium">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" wire:model="{{ $name }}" x-bind:type="lihat ? 'text' : 'password'" type="password"
           autocomplete="{{ $autocomplete }}" autocapitalize="none" spellcheck="false" required @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-galat" @endif
           class="block min-h-[3rem] w-full rounded-lg border border-gray-600 px-3 text-base" />
    <button type="button" x-on:click="lihat = ! lihat" x-bind:aria-pressed="lihat.toString()" aria-pressed="false"
            class="min-h-[3rem] rounded-lg px-3 font-semibold text-primary-700 underline">
        Tampilkan sandi
    </button>
    @if ($error)
        <p id="{{ $name }}-galat" class="font-medium text-danger-700" role="alert">{{ $error }}</p>
    @endif
</div>
