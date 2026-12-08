<x-filament-panels::page>
    <div class="flex items-center gap-3">
        <label for="tahun" class="text-sm font-medium">Tahun</label>
        <select id="tahun" wire:model.live="tahun" class="fi-input rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-gray-700">
            @foreach ($tahunPilihan as $t)
                <option value="{{ $t }}">{{ $t }}</option>
            @endforeach
        </select>
    </div>

    {{-- Tabel laporan dibandingkan antarbaris: di HP boleh digulir ke samping di dalam kotaknya sendiri (WCAG 1.4.10), bisa difokus dan bernama. --}}
    <div role="region" aria-label="Kepatuhan iuran per wilayah" tabindex="0" class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left dark:bg-white/5">
                <tr>
                    <th class="px-3 py-2">Wilayah</th>
                    <th class="px-3 py-2 text-right">Terdaftar</th>
                    <th class="px-3 py-2 text-right">Lunas</th>
                    <th class="px-3 py-2 text-right">%</th>
                    <th class="px-3 py-2 text-right">Infaq Yayasan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                @forelse ($baris as $b)
                    <tr>
                        <td class="px-3 py-2">{{ $b['wilayah'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $b['terdaftar'] }}</td>
                        <td class="px-3 py-2 text-right">{{ $b['lunas'] }}</td>
                        <td class="px-3 py-2 text-right">{{ number_format($b['persen'], 1, ',', '.') }}%</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ \App\Support\Rupiah::format($b['infaq_yayasan']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-4 text-center text-gray-500">Belum ada wilayah.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="bg-gray-50 font-semibold dark:bg-white/5">
                <tr>
                    <td class="px-3 py-2">Total</td>
                    <td class="px-3 py-2 text-right">{{ $total['terdaftar'] }}</td>
                    <td class="px-3 py-2 text-right">{{ $total['lunas'] }}</td>
                    <td class="px-3 py-2 text-right">{{ number_format($total['persen'], 1, ',', '.') }}%</td>
                    <td class="px-3 py-2 text-right whitespace-nowrap">{{ \App\Support\Rupiah::format($total['infaq_yayasan']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</x-filament-panels::page>
