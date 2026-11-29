<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use DateTimeImmutable;

/**
 * Normalizza date e orari letti dal modello. Le date ambigue con giorno in testa
 * vengono sempre interpretate all'italiana (GG/MM/AAAA). Valori non validi → null.
 */
final class DateNormalizer
{
    private const ITALIAN_MONTHS = [
        'gen' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mag' => 5, 'giu' => 6,
        'lug' => 7, 'ago' => 8, 'set' => 9, 'ott' => 10, 'nov' => 11, 'dic' => 12,
    ];

    private const MIN_YEAR = 1970;

    public static function normalizeDate(?string $raw): ?DateTimeImmutable
    {
        if ($raw === null) {
            return null;
        }
        $s = mb_strtolower(trim($raw));
        if ($s === '') {
            return null;
        }

        // Rimuove un eventuale orario attaccato ("2024-03-15T10:30", "15/03/2024 10:30").
        $s = (string) preg_replace('/(?:t|\s+(?:ore\s+)?)\d{1,2}[:.]\d{2}(?:[:.]\d{2})?$/u', '', $s);

        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $s, $m) === 1) {
            return self::build((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})$/', $s, $m) === 1) {
            return self::build(self::expandYear($m[3]), (int) $m[2], (int) $m[1]);
        }

        if (preg_match('/^(\d{1,2})\s*[-\/ ]?\s*([a-z]{3})[a-z]*\.?\s*[-\/ ]?\s*(\d{4}|\d{2})$/u', $s, $m) === 1) {
            $month = self::ITALIAN_MONTHS[$m[2]] ?? null;

            return $month === null ? null : self::build(self::expandYear($m[3]), $month, (int) $m[1]);
        }

        return null;
    }

    /**
     * Restituisce "HH:MM" oppure null. Accetta "9:05", "09.05", "09:05:33", "9h05".
     */
    public static function normalizeTime(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $s = strtolower(trim($raw));
        if (preg_match('/^(\d{1,2})[:.h](\d{2})(?:[:.](\d{2}))?$/', $s, $m) !== 1) {
            return null;
        }
        $hour = (int) $m[1];
        $minute = (int) $m[2];
        $second = isset($m[3]) ? (int) $m[3] : 0;
        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    private static function expandYear(string $year): int
    {
        return strlen($year) === 2 ? 2000 + (int) $year : (int) $year;
    }

    private static function build(int $year, int $month, int $day): ?DateTimeImmutable
    {
        if ($year < self::MIN_YEAR || !checkdate($month, $day, $year)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%02d-%02d', $year, $month, $day));

        return $date === false ? null : $date;
    }
}
