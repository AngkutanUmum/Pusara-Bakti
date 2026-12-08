{{-- Antrean persetujuan: Pimpinan melihat kartu di semua lebar layar (Tugas 7: tabel 7 kolom terpotong di 1280px dengan huruf 18px). Peran lain: tabel biasa. --}}
@php
    $pimpinan = auth()->user()?->peran === \App\Enums\Peran::Pimpinan;
    $records = $pimpinan ? $this->getTableRecords() : collect();
    $riwayat = $this->activeTab === 'riwayat';
@endphp
<x-filament-panels::page @class(['fi-resource-list-records-page', 'fi-resource-persetujuan'])>
    <div class="flex flex-col gap-y-6">
        <x-filament-panels::resources.tabs />

        @if ($pimpinan)
            <div class="kartu-persetujuan">
                @forelse ($records as $p)
                    <article class="kp-kartu" wire:key="kartu-{{ $p->id }}">
                        <h2 class="kp-judul">{{ \App\Filament\Resources\PersetujuanResource::judulKartu($p) }}</h2>
                        <p class="kp-nominal">{{ \App\Support\Rupiah::format($p->jumlah) }}</p>
                        <p class="kp-meta">Diajukan {{ $p->pemohon?->name ?? '-' }}, {{ $p->diajukan_pada?->translatedFormat('j F Y') }}</p>
                        <p class="kp-uraian">{{ $p->uraian }}</p>
                        @if ($p->status === \App\Enums\StatusPersetujuan::Menunggu)
                            <div class="kp-aksi">
                                {{ ($this->setujuiAction)(['id' => $p->id])->size('lg')->extraAttributes(['class' => 'kp-tombol']) }}
                                {{ ($this->tolakAction)(['id' => $p->id])->size('lg')->outlined()->extraAttributes(['class' => 'kp-tombol']) }}
                            </div>
                        @else
                            <p class="kp-meta">
                                <x-filament::badge :color="$p->status->warna()">{{ $p->status->label() }}</x-filament::badge>
                                oleh {{ $p->pemutus?->name ?? '-' }}
                            </p>
                            @if ($p->catatan_keputusan)
                                <p class="kp-uraian">Catatan: {{ $p->catatan_keputusan }}</p>
                            @endif
                        @endif
                    </article>
                @empty
                    <p class="kp-kosong">{{ $riwayat ? 'Belum ada keputusan yang tercatat.' : 'Tidak ada pengajuan yang menunggu keputusan. Terima kasih, Bapak/Ibu.' }}</p>
                @endforelse
                @if ($records instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $records->total())
                    <x-filament::pagination class="kp-halaman" :paginator="$records" :page-options="[10, 25, 50]" current-page-option-property="tableRecordsPerPage" />
                @endif
            </div>
        @endif

        {{-- Tabel tetap dirender untuk Pimpinan (tab, paginasi, dan aksi memakai state tabel), tetapi hanya .fi-ta-ctn yang disembunyikan: modal aksi ada di luarnya. --}}
        <div @class(['kp-tabel-tersembunyi' => $pimpinan])>
            {{ $this->table }}
        </div>
    </div>
</x-filament-panels::page>
