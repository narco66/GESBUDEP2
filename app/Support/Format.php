<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class Format
{
    /** Devise par défaut de l'application (configurable via config/gesbudep). */
    public static function devise(): string
    {
        return (string) config('gesbudep.devise', 'FCFA');
    }

    /**
     * Montant au format francophone : 1 234 567,89
     * (NUMERIC(20,4) → 2 décimales par défaut ; 0 pour les entiers).
     */
    public static function money(float|int|string|null $amount, int $decimals = 0): string
    {
        return number_format((float) ($amount ?? 0), $decimals, ',', ' ');
    }

    /** Montant suffixé de la devise : 1 234 567,89 FCFA */
    public static function montant(float|int|string|null $amount, ?string $devise = null, int $decimals = 0): string
    {
        return static::money($amount, $decimals).' '.($devise ?? static::devise());
    }

    public static function percent(float|int|null $value, int $decimals = 2): string
    {
        return number_format((float) ($value ?? 0), $decimals, ',', ' ').' %';
    }

    /** Taille de fichier lisible : 12,3 Ko · 4,5 Mo. */
    public static function fileSize(?int $bytes): string
    {
        $bytes = (int) ($bytes ?? 0);
        if ($bytes < 1024) {
            return $bytes.' o';
        }
        $units = ['Ko', 'Mo', 'Go', 'To'];
        $value = $bytes / 1024;
        $i = 0;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return number_format($value, 1, ',', ' ').' '.$units[$i];
    }

    /** Montant entier converti en toutes lettres (français), suffixé de la devise. */
    public static function enLettres(float|int|string|null $amount, ?string $devise = null): string
    {
        $n = (int) round((float) ($amount ?? 0));
        $devise = $devise ?? static::devise();
        $mots = ucfirst(static::nombreEnLettres($n));
        // « de francs » pour les multiples exacts de million/milliard.
        $de = ($n >= 1000000 && $n % 1000000 === 0) ? 'de ' : '';
        $unite = $devise === 'FCFA' ? 'francs CFA' : $devise;

        return $mots.' '.$de.$unite;
    }

    private static function nombreEnLettres(int $n): string
    {
        if ($n === 0) {
            return 'zéro';
        }
        $unites = ['', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
            'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
        $dizaines = ['', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt'];

        $centaines = function (int $c) use ($unites, $dizaines, &$centaines): string {
            if ($c < 20) {
                return $unites[$c];
            }
            if ($c < 100) {
                $d = intdiv($c, 10);
                $u = $c % 10;
                if ($d === 7 || $d === 9) {
                    $base = $dizaines[$d];
                    $reste = $unites[10 + $u];

                    return $base.'-'.$reste;
                }
                $mot = $dizaines[$d];
                if ($u === 1 && $d !== 8) {
                    return $mot.' et un';
                }
                if ($u > 0) {
                    return $mot.'-'.$unites[$u];
                }

                return $d === 8 ? $mot.'s' : $mot;
            }
            $cent = intdiv($c, 100);
            $reste = $c % 100;
            $mot = ($cent > 1 ? $unites[$cent].' ' : '').'cent';
            if ($cent > 1 && $reste === 0) {
                $mot .= 's';
            }

            return $reste > 0 ? $mot.' '.$centaines($reste) : $mot;
        };

        $paliers = [1000000000 => 'milliard', 1000000 => 'million', 1000 => 'mille'];
        $out = '';
        foreach ($paliers as $val => $nom) {
            if ($n >= $val) {
                $q = intdiv($n, $val);
                $n %= $val;
                if ($nom === 'mille') {
                    // « cent » invariable devant « mille ».
                    $qWords = preg_replace('/cents$/', 'cent', $centaines($q));
                    $out .= ($q > 1 ? $qWords.' ' : '').'mille ';
                } else {
                    $out .= $centaines($q).' '.$nom.($q > 1 ? 's' : '').' ';
                }
            }
        }
        if ($n > 0) {
            $out .= $centaines($n);
        }

        return trim($out);
    }

    /** Date au format jj/mm/aaaa. */
    public static function dateFr(mixed $date): string
    {
        return static::carbon($date)?->format('d/m/Y') ?? '—';
    }

    /** Date + heure au format jj/mm/aaaa HH:mm. */
    public static function dateHeureFr(mixed $date): string
    {
        return static::carbon($date)?->format('d/m/Y H:i') ?? '—';
    }

    private static function carbon(mixed $date): ?CarbonInterface
    {
        if ($date === null || $date === '') {
            return null;
        }

        if ($date instanceof CarbonInterface) {
            return $date;
        }

        try {
            return Carbon::parse($date);
        } catch (\Throwable) {
            return null;
        }
    }
}
