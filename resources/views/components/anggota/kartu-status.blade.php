{{-- Status selalu berupa teks + ikon berbeda; warna hanya penguat (lihat .status-anggota di theme.css). --}}
@props(['label', 'status', 'keterangan' => null])
@php
    $ikon = [
        'lunas' => 'heroicon-o-check-circle',
        'sebagian' => 'heroicon-o-clock',
        'belum' => 'heroicon-o-exclamation-circle',
    ][$status];
@endphp
<section {{ $attributes->class('kartu-anggota') }}>
    <h2 class="judul-kartu">{{ $label }}</h2>
    <p class="status-anggota mt-2" data-status="{{ $status }}">
        <span data-ikon-status="{{ $status }}" aria-hidden="true">
            <x-filament::icon :icon="$ikon" class="h-7 w-7" />
        </span>
        <span>{{ __('istilah_anggota.status_'.$status) }}</span>
    </p>
    @if (filled($keterangan))
        <p class="mt-2">{{ $keterangan }}</p>
    @endif
    {{ $slot }}
</section>
