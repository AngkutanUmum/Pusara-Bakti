<x-filament-panels::page>
    @if ($selesai)
        <x-filament::section heading="Kasus ditutup">
            <p>Kasus {{ $record->nomor }} sudah ditutup.</p>
            <h3 class="mt-4 font-semibold">Bahan menipis</h3>
            @if ($menipis === [])
                <p class="text-sm text-gray-500">Tidak ada bahan yang menipis.</p>
            @else
                <ul class="list-disc pl-5">
                    @foreach ($menipis as $m)
                        <li>{{ $m }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="mt-4">
                <x-filament::button tag="a" :href="\App\Filament\Resources\KasusResource::getUrl('view', ['record' => $record])" size="xl">Kembali ke kasus</x-filament::button>
            </div>
        </x-filament::section>
    @elseif ($this->tertutup())
        <x-filament::section>Kasus ini sudah ditutup.</x-filament::section>
    @else
        @if ($galat !== [])
            <x-filament::section heading="Yang belum terpenuhi">
                <ul class="list-disc pl-5 text-danger-600">
                    @foreach ($galat as $g)
                        <li>{{ $g }}</li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif

        <x-filament::section heading="Hasil pengembalian dan pemakaian">
            <div class="space-y-4">
                @forelse ($this->itemDibawa() as $i)
                    <div class="rounded-lg border p-3">
                        <div class="font-medium">{{ $i->jenis === 'aset' ? $i->aset?->nama : $i->bahan?->nama }} · dibawa {{ $i->jumlah_dibawa }}</div>
                        @if ($i->jenis === 'aset' && $i->jumlah_baik !== null)
                            <div class="text-sm text-gray-500">Tercatat: baik {{ $i->jumlah_baik }}, rusak {{ $i->jumlah_rusak }}, hilang {{ $i->jumlah_hilang }}</div>
                        @elseif ($i->jenis === 'bahan' && $i->jumlah_terpakai !== null)
                            <div class="text-sm text-gray-500">Tercatat: terpakai {{ $i->jumlah_terpakai }}</div>
                        @elseif ($i->jenis === 'aset')
                            <div class="grid grid-cols-3 gap-2 mt-2">
                                @foreach (['baik' => 'Baik', 'rusak' => 'Rusak', 'hilang' => 'Hilang'] as $k => $l)
                                    <label class="text-sm">{{ $l }}
                                        <x-filament::input.wrapper><x-filament::input type="number" min="0" wire:model="data.aset.{{ $i->id }}.{{ $k }}" /></x-filament::input.wrapper>
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <label class="text-sm block mt-2">Terpakai
                                <x-filament::input.wrapper><x-filament::input type="number" min="0" wire:model="data.bahan.{{ $i->id }}.terpakai" /></x-filament::input.wrapper>
                            </label>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Tidak ada item yang dibawa.</p>
                @endforelse
            </div>
        </x-filament::section>

        @php($tg = $this->tunggakan())
        <x-filament::section heading="Tunggakan iuran">
            @if ($tg['berpotensi_hilang_hak'])
                <x-filament::badge color="danger">Berpotensi kehilangan hak</x-filament::badge>
            @endif
            @forelse ($tg['tagihan'] as $t)
                <div class="text-sm">{{ $t->tahun }}: sisa {{ \App\Support\Rupiah::format($t->sisa()) }}</div>
            @empty
                <p class="text-sm text-gray-500">Tidak ada tunggakan.</p>
            @endforelse
            @php($opsi = $this->opsiKeputusan())
            @if ($record->jenis_almarhum === \App\Enums\JenisAlmarhum::Keluarga)
                @if ($tg['tagihan']->isNotEmpty())
                    <p class="text-sm text-gray-500 mt-2">Tunggakan ini milik KK yang masih hidup. Ini hanya informasi, tidak perlu keputusan.</p>
                @endif
            @elseif (array_keys($opsi) !== [\App\Enums\KeputusanTunggakan::TidakAda->value])
                <label class="block mt-3 text-sm">Keputusan tunggakan
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="data.keputusan_tunggakan">
                            @foreach ($opsi as $nilai => $label)
                                <option value="{{ $nilai }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
            <label class="block mt-3 text-sm">Catatan{{ ($data['keputusan_tunggakan'] ?? null) === \App\Enums\KeputusanTunggakan::DicatatManual->value ? ' (wajib: jelaskan cara penyelesaian tunggakan)' : '' }}
                <x-filament::input.wrapper><x-filament::input type="text" wire:model="data.catatan" /></x-filament::input.wrapper>
            </label>
        </x-filament::section>

        @if (($calon = $this->calonPenerus()) !== [])
            <x-filament::section heading="Penerus KK">
                <label class="block text-sm">Penerus KK (wajib)
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model="data.penerus_id">
                            <option value="">Pilih penerus</option>
                            @foreach ($calon as $id => $nama)
                                <option value="{{ $id }}">{{ $nama }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </x-filament::section>
        @endif

        <x-filament::button wire:click="tutup" size="xl" color="danger" class="w-full">Tutup kasus</x-filament::button>
    @endif
</x-filament-panels::page>
