<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Keuangan</title>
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
    <h1>Laporan Keuangan Yayasan Pusara Bakti</h1>
    <div>Periode {{ $dari->translatedFormat('j F Y') }} sampai {{ $sampai->translatedFormat('j F Y') }}</div>

    <h2>Saldo awal: {{ \App\Support\Rupiah::format($r['saldo_awal']) }}</h2>

    <h2>Pemasukan per kategori</h2>
    <table>
        @foreach ($r['pemasukan'] as $nama => $jumlah)
            <tr><td>{{ $nama }}</td><td class="r">{{ \App\Support\Rupiah::format($jumlah) }}</td></tr>
        @endforeach
        <tr class="t"><td>Total pemasukan</td><td class="r">{{ \App\Support\Rupiah::format($r['total_masuk']) }}</td></tr>
    </table>

    <h2>Pengeluaran per kategori</h2>
    <table>
        @foreach ($r['pengeluaran'] as $nama => $jumlah)
            <tr><td>{{ $nama }}</td><td class="r">{{ \App\Support\Rupiah::format($jumlah) }}</td></tr>
        @endforeach
        <tr class="t"><td>Total pengeluaran</td><td class="r">{{ \App\Support\Rupiah::format($r['total_keluar']) }}</td></tr>
    </table>

    <h2>Saldo akhir: {{ \App\Support\Rupiah::format($r['saldo_akhir']) }}</h2>
    <table>
        @foreach ($akun as $nama => $saldo)
            <tr><td>Akun {{ $nama }}</td><td class="r">{{ \App\Support\Rupiah::format($saldo) }}</td></tr>
        @endforeach
    </table>

    <h2>Titipan Infaq Yayasan (kumulatif)</h2>
    <table>
        <tr><td>Diterima</td><td class="r">{{ \App\Support\Rupiah::format($r['titipan_yayasan']['diterima']) }}</td></tr>
        <tr><td>Disetor</td><td class="r">{{ \App\Support\Rupiah::format($r['titipan_yayasan']['disetor']) }}</td></tr>
        <tr class="t"><td>Sisa titipan</td><td class="r">{{ \App\Support\Rupiah::format($r['titipan_yayasan']['sisa']) }}</td></tr>
        <tr class="t"><td>Saldo bersih Pusara Bakti</td><td class="r">{{ \App\Support\Rupiah::format($r['saldo_bersih_pb']) }}</td></tr>
    </table>
</body>
</html>
