@props(['record'])
@use('App\Filament\Anggota\Resources\KeluargaSayaResource', 'R')
<section class="kartu-anggota" data-kartu-keluarga>
    <h2 class="judul-kartu break-words">{{ $record->nama }}</h2>
    <dl class="mt-2 grid gap-2">
        <div><dt>{{ __('istilah_anggota.hubungan') }}</dt><dd class="break-words font-bold">{{ $record->hubungan }}</dd></div>
        <div><dt>{{ __('istilah_anggota.ditanggung') }}</dt><dd>{{ $record->ditanggung ? __('istilah_anggota.ya') : __('istilah_anggota.tidak') }}</dd></div>
        <div><dt>{{ __('istilah_anggota.status') }}</dt><dd>{{ R::status($record->status) }}</dd></div>
    </dl>
</section>
