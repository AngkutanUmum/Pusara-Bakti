{{-- Daftar resource anggota: kartu di layar < 768px, tabel hanya di layar lebar. Kosong: satu kalimat di semua lebar. --}}
@php($records = $this->getTableRecords())
<x-filament-panels::page>
    @if ($records->isEmpty())
        <p class="kartu-anggota">{{ __('istilah_anggota.belum_ada_data') }}</p>
    @else
        <div class="grid gap-3 md:hidden">
            @foreach ($records as $record)
                <x-dynamic-component :component="$this::KARTU" :record="$record" />
            @endforeach
        </div>

        <div class="hidden md:block">
            {{ $this->table }}
        </div>
    @endif
</x-filament-panels::page>
