@props(['name', 'label', 'autocomplete' => 'current-password', 'error' => null])
{{-- Ikon mata di dalam isian (sama dengan panel pengurus); aria-label + aria-pressed membawa nama dan keadaannya. Type diganti lewat Alpine; autocomplete tetap pada input. --}}
<div x-data="{ lihat: false }" class="space-y-2">
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $name }}" name="{{ $name }}" wire:model="{{ $name }}" x-bind:type="lihat ? 'text' : 'password'" type="password"
               autocomplete="{{ $autocomplete }}" autocapitalize="none" spellcheck="false" required @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-galat" @endif
               class="block min-h-[3rem] w-full rounded-lg border-0 bg-white pe-12 ps-3 text-base shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600" />
        <button type="button" x-on:click="lihat = ! lihat" x-bind:aria-pressed="lihat.toString()" aria-pressed="false"
                aria-label="Tampilkan sandi" title="Tampilkan sandi"
                class="absolute inset-y-0 end-0 flex w-12 items-center justify-center rounded-e-lg text-gray-500 hover:text-primary-700">
            <span x-show="! lihat"><x-filament::icon icon="heroicon-m-eye" class="h-5 w-5" /></span>
            <span x-show="lihat" x-cloak><x-filament::icon icon="heroicon-m-eye-slash" class="h-5 w-5" /></span>
        </button>
    </div>
    @if ($error)
        <p id="{{ $name }}-galat" class="font-medium text-danger-700" role="alert">{{ $error }}</p>
    @endif
</div>
