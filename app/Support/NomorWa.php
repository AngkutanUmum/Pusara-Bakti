<?php

namespace App\Support;

class NomorWa
{
    /** Hasil `+62…` (9–13 digit setelah +62), atau null bila kosong / bukan nomor Indonesia valid. */
    public static function normalisasi(?string $mentah): ?string
    {
        $digit = preg_replace('/\D+/', '', (string) $mentah);

        if (str_starts_with($digit, '62')) {
            $digit = substr($digit, 2);
            // "+62 (0)812…" / "+62 0812…": buang satu nol awal setelah kode negara.
            if (str_starts_with($digit, '0')) {
                $digit = substr($digit, 1);
            }
        } elseif (str_starts_with($digit, '0')) {
            $digit = substr($digit, 1);
        } else {
            return null;
        }

        return preg_match('/^\d{9,13}$/', $digit) ? '+62'.$digit : null;
    }

    public static function tautan(string $noWa, string $pesan): string
    {
        return 'https://wa.me/'.ltrim($noWa, '+').'?text='.rawurlencode($pesan);
    }
}
