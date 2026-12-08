@props(['record'])
@use('App\Enums\StatusPermintaan')
@php
    $ikon = match ($record->status) {
        StatusPermintaan::Menunggu => 'heroicon-o-clock',
        StatusPermintaan::Disetujui => 'heroicon-o-check-circle',
        StatusPermintaan::Ditolak => 'heroicon-o-x-circle',
    };
@endphp
<section class="kartu-anggota" data-kartu-permintaan>
    <h2 class="judul-kartu break-words">{{ __('istilah_anggota.jenis_'.$record->jenis->value) }}</h2>
    <p class="status-anggota mt-2" data-status="{{ $record->status->value }}">
        <span class="shrink-0" aria-hidden="true"><x-filament::icon :icon="$ikon" class="h-7 w-7" /></span>
        <span>{{ $record->status->label() }}</span>
    </p>
    <dl class="mt-2 grid gap-2">
        <div><dt>{{ __('istilah_anggota.diajukan') }}</dt><dd>{{ $record->created_at->translatedFormat('d F Y') }}</dd></div>
        @if (filled($record->catatan))
            <div><dt>{{ __('istilah_anggota.catatan_saya') }}</dt><dd class="break-words">{{ $record->catatan }}</dd></div>
        @endif
        @if (filled($record->catatan_penanganan))
            <div><dt>{{ __('istilah_anggota.catatan_pengurus') }}</dt><dd class="break-words font-bold">{{ $record->catatan_penanganan }}</dd></div>
        @endif
    </dl>
</section>
