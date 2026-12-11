@props(['record'])
@use('App\Filament\Anggota\Resources\TagihanSayaResource', 'R')
<x-anggota.kartu-status data-kartu-tagihan
    :label="__('istilah_anggota.iuran_tahun', ['tahun' => $record->tahun])"
    :status="R::statusKartu($record)"
    :keterangan="$record->diputihkan() ? __('istilah_anggota.diputihkan') : null">
    <dl class="mt-4 grid gap-3">
        <div>
            <dt>{{ __('istilah_anggota.sisa_tagihan') }}</dt>
            <dd class="angka-besar">{{ \App\Support\Rupiah::format($record->sisa()) }}</dd>
        </div>
        <div>
            <dt>{{ __('istilah_anggota.sudah_dibayar') }}</dt>
            <dd class="font-bold">{{ \App\Support\Rupiah::format($record->terbayar()) }}</dd>
        </div>
        <div>
            <dt>{{ __('istilah_anggota.jumlah_tagihan') }}</dt>
            <dd class="font-bold">{{ \App\Support\Rupiah::format($record->nominal()) }} · {{ $record->anggota?->nama }}</dd>
        </div>
    </dl>
    <x-filament::link class="mt-3" :href="R::getUrl('view', ['record' => $record])">
        {{ __('istilah_anggota.lihat_riwayat') }}
    </x-filament::link>
</x-anggota.kartu-status>
