@props(['record'])
@use('App\Filament\Anggota\Resources\KeluargaSayaResource', 'R')
<section class="kartu-anggota" data-kartu-keluarga>
    <h2 class="judul-kartu break-words">{{ $record->nama }}</h2>
    <dl class="mt-2 grid gap-2">
        <div><dt>{{ __('istilah_anggota.hubungan') }}</dt><dd class="break-words font-bold">{{ R::hubungan($record->hubungan) }}</dd></div>
        <div><dt>{{ __('istilah_anggota.status') }}</dt><dd class="font-bold">{{ R::status($record) }}</dd></div>
    </dl>
</section>
