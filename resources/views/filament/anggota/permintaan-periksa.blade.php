<div class="grid gap-3">
    <p>{{ __('istilah_anggota.periksa_keterangan') }}</p>
    <dl class="kartu-anggota grid gap-3">
        @foreach ($baris as $label => $nilai)
            <div>
                <dt>{{ $label }}</dt>
                <dd class="break-words font-semibold">{{ $nilai }}</dd>
            </div>
        @endforeach
    </dl>
</div>
