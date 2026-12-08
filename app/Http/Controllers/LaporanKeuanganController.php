<?php

namespace App\Http\Controllers;

use App\Exports\LaporanKeuanganExport;
use App\Services\LaporanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class LaporanKeuanganController extends Controller
{
    /** @return array{0: Carbon, 1: Carbon} */
    private function periode(Request $request): array
    {
        $data = $request->validate(['dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari']]);

        return [Carbon::parse($data['dari'])->startOfDay(), Carbon::parse($data['sampai'])->startOfDay()];
    }

    public function excel(Request $request, LaporanService $laporan)
    {
        [$dari, $sampai] = $this->periode($request);

        return Excel::download(
            new LaporanKeuanganExport($laporan->ringkasan($dari, $sampai), $dari, $sampai),
            "laporan-keuangan-{$dari->toDateString()}-{$sampai->toDateString()}.xlsx",
        );
    }

    public function pdf(Request $request, LaporanService $laporan)
    {
        [$dari, $sampai] = $this->periode($request);

        return Pdf::loadView('pdf.laporan-keuangan', [
            'r' => $laporan->ringkasan($dari, $sampai),
            'akun' => $laporan->saldoPerAkun($sampai),
            'dari' => $dari,
            'sampai' => $sampai,
        ])->download("laporan-keuangan-{$dari->toDateString()}-{$sampai->toDateString()}.pdf");
    }
}
