{{-- Satu baris label + nilai. gaya: biasa | tebal | total (garis atas, tebal) | sub (abu-abu, menjorok) --}}
@props(['label', 'nilai', 'gaya' => 'biasa'])
<tr @class(['border-t' => $gaya === 'total', 'font-semibold' => in_array($gaya, ['tebal', 'total']), 'text-gray-500' => $gaya === 'sub'])>
    <th scope="row" @class(['py-1 text-left', 'font-normal' => in_array($gaya, ['biasa', 'sub']), 'pl-4' => $gaya === 'sub'])>{{ $label }}</th>
    <td @class(['py-1 text-right whitespace-nowrap', 'text-danger-700' => str_starts_with((string) $nilai, '-')])>{{ $nilai }}</td>
</tr>
