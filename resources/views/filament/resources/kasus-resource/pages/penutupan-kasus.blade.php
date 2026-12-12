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
                        <div class="font-medium">{{ $i->namaBarang() }} · dibawa {{ $i->jumlah }}</div>
                        @if ($i->adalahAset() && $i->sudahDinilai())
                            <div class="text-sm text-gray-500">Tercatat: baik {{ $i->jumlahBaik() }}, rusak {{ $i->jumlah_rusak }}, hilang {{ $i->jumlah_hilang }}</div>
                        @elseif ($i->sudahDinilai())
                            <div class="text-sm text-gray-500">Tercatat: terpakai {{ $i->jumlah_terpakai }}</div>
                        @elseif ($i->adalahAset())
                            <p class="text-sm text-gray-500 mt-1">Kembali baik dihitung otomatis: dibawa − rusak − hilang.</p>
                            <div class="grid grid-cols-2 gap-2 mt-2">
                                @foreach (['rusak' => 'Rusak', 'hilang' => 'Hilang'] as $k => $l)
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
            @if ($tg['tagihan']->isNotEmpty())
                <p class="text-sm text-gray-500 mt-2">Tunggakan ini tagihan KK; kasus tetap bisa ditutup.</p>
            @endif
            @if ($this->pemutihanMenunggu())
                <x-filament::badge color="warning" class="mt-3">Pemutihan menunggu keputusan pimpinan</x-filament::badge>
            @elseif ($this->bisaAjukanPemutihan())
                <x-filament::button wire:click="ajukanPemutihan" color="warning" class="mt-3">Ajukan pemutihan</x-filament::button>
            @endif
            <label class="block mt-3 text-sm">Catatan penutupan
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
