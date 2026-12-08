<?php

namespace App\Http\Controllers;

use App\Exports\RekapKasusExport;
use App\Services\LaporanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class RekapKasusController extends Controller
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
            new RekapKasusExport($laporan->rekapKasus($dari, $sampai), $dari, $sampai),
            "rekap-kasus-{$dari->toDateString()}-{$sampai->toDateString()}.xlsx",
        );
    }

    public function pdf(Request $request, LaporanService $laporan)
    {
        [$dari, $sampai] = $this->periode($request);

        return Pdf::loadView('pdf.rekap-kasus', [
            'r' => $laporan->rekapKasus($dari, $sampai),
            'jenis' => RekapKasusExport::JENIS,
            'dari' => $dari,
            'sampai' => $sampai,
        ])->download("rekap-kasus-{$dari->toDateString()}-{$sampai->toDateString()}.pdf");
    }
}
