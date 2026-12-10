<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Kasus</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 14px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 3px 4px; border-bottom: 1px solid #ddd; }
        td.r { text-align: right; white-space: nowrap; }
        tr.t td { font-weight: bold; }
    </style>
</head>
<body>
    <h1>Rekap Kasus Yayasan Pusara Bakti</h1>
    <div>Periode (tanggal lapor) {{ $dari->translatedFormat('j F Y') }} sampai {{ $sampai->translatedFormat('j F Y') }}</div>

    <h2>Kasus per jenis almarhum</h2>
    <table>
        @foreach ($r['jumlah_per_jenis'] as $kunci => $n)
            <tr><td>{{ $jenis[$kunci] ?? $kunci }}</td><td class="r">{{ $n }}</td></tr>
        @endforeach
        <tr class="t"><td>Total</td><td class="r">{{ array_sum($r['jumlah_per_jenis']) }}</td></tr>
    </table>

    <h2>Kasus per wilayah</h2>
    <table>
        @foreach ($r['per_wilayah'] as $nama => $n)
            <tr><td>{{ $nama }}</td><td class="r">{{ $n }}</td></tr>
        @endforeach
    </table>

    <h2>Uang kasus</h2>
    <table>
        <tr><td>Uang duka dibayar</td><td class="r">{{ \App\Support\Rupiah::format($r['uang_duka']) }}</td></tr>
        <tr><td>Santunan dibayar</td><td class="r">{{ \App\Support\Rupiah::format($r['santunan']) }}</td></tr>
        <tr><td>Biaya lapangan</td><td class="r">{{ \App\Support\Rupiah::format($r['biaya_lapangan']) }}</td></tr>
        <tr><td>Penerimaan biaya bukan anggota</td><td class="r">{{ \App\Support\Rupiah::format($r['penerimaan_non_anggota']) }}</td></tr>
    </table>
</body>
</html>
