@props(['record', 'judul' => 'h2']){{-- h3 bila kartu berada di bawah judul h2, mis. di beranda --}}
@use('App\Filament\Anggota\Resources\KasusSayaResource', 'R')
<section class="kartu-anggota" data-kartu-kasus>
    <{{ $judul }} class="judul-kartu break-words">{{ $record->nama_almarhum }}</{{ $judul }}>
    <dl class="mt-2 grid gap-2">
        <div><dt>{{ __('istilah_anggota.tahap') }}</dt><dd class="font-bold">{{ R::tahap($record->status) }}</dd></div>
        <div><dt>{{ __('istilah_anggota.tanggal_meninggal') }}</dt><dd>{{ $record->tanggal_meninggal?->translatedFormat('d F Y') ?? '-' }}</dd></div>
        <div><dt>{{ __('istilah_anggota.nomor') }}</dt><dd class="break-words">{{ $record->nomor }}</dd></div>
    </dl>
    <x-filament::link class="mt-3" :href="R::getUrl('view', ['record' => $record])">
        {{ __('istilah_anggota.lihat_rincian') }}
    </x-filament::link>
</section>
