<?php

namespace App\Support;

/** Rasio kontras WCAG 2.2 antara dua warna hex. */
class Kontras
{
    public static function rasio(string $hexA, string $hexB): float
    {
        [$a, $b] = [self::luminansi($hexA), self::luminansi($hexB)];

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private static function luminansi(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = preg_replace('/(.)/', '$1$1', $hex);
        }
        if (! preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            throw new \InvalidArgumentException("Warna hex tidak valid: {$hex}");
        }
        [$r, $g, $b] = array_map(function ($c) {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
