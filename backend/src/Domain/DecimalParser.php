<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

use InvalidArgumentException;

/**
 * Converte numeri scritti in formato italiano (1.234,56) o internazionale (1,234.56)
 * in una stringa decimale canonica ("-1234.56"), senza mai passare da float.
 *
 * Regole per il separatore:
 * - se compaiono sia "." sia ",", l'ultimo dei due è il separatore decimale;
 * - se un solo separatore compare più volte, è il separatore delle migliaia;
 * - se compare una sola volta seguito da esattamente 3 cifre e la parte intera non è "0",
 *   viene interpretato come migliaia solo se $threeDigitGroupIsThousands è true
 *   ("1.000" → 1000 per gli importi; "1,500" → 1.5 per le quantità in kg).
 */
final class DecimalParser
{
    private const MAX_INTEGER_DIGITS = 15;

    private const CURRENCY_TOKENS = '/(€|\bEURO?\b|\bUSD\b|\$|£|\bGBP\b|\bCHF\b|\bFr\.)/iu';

    /**
     * @throws InvalidArgumentException se la stringa non rappresenta un numero
     */
    public static function parse(string $raw, bool $threeDigitGroupIsThousands = true): string
    {
        [$negative, $integer, $fraction] = self::split($raw, $threeDigitGroupIsThousands);

        $result = $integer . ($fraction !== '' ? '.' . $fraction : '');

        return $negative && self::isNonZero($integer, $fraction) ? '-' . $result : $result;
    }

    /**
     * Come parse(), ma rimuove gli zeri decimali finali ("22.00" → "22", "1.500" → "1.5").
     */
    public static function parseCompact(string $raw, bool $threeDigitGroupIsThousands = false): string
    {
        [$negative, $integer, $fraction] = self::split($raw, $threeDigitGroupIsThousands);
        $fraction = rtrim($fraction, '0');

        $result = $integer . ($fraction !== '' ? '.' . $fraction : '');

        return $negative && self::isNonZero($integer, $fraction) ? '-' . $result : $result;
    }

    /**
     * @return array{0: bool, 1: string, 2: string} [negativo, parte intera, parte decimale]
     */
    public static function split(string $raw, bool $threeDigitGroupIsThousands = true): array
    {
        $s = trim(str_replace(["\u{00A0}", "\u{202F}", "\u{2007}", "\t"], ' ', $raw));
        if ($s === '') {
            throw new InvalidArgumentException('Stringa numerica vuota');
        }

        $negative = false;
        if (preg_match('/^\((.*)\)$/u', $s, $m) === 1) {
            $negative = true;
            $s = trim($m[1]);
        }

        $s = (string) preg_replace(self::CURRENCY_TOKENS, '', $s);
        $s = str_replace([' ', "'", "\u{2019}"], '', $s);
        $s = str_replace("\u{2212}", '-', $s); // segno meno tipografico

        if (str_starts_with($s, '+')) {
            $s = substr($s, 1);
        } elseif (str_starts_with($s, '-')) {
            $negative = !$negative;
            $s = substr($s, 1);
        } elseif (str_ends_with($s, '-')) { // "1,00-" come negli sconti stampati
            $negative = !$negative;
            $s = substr($s, 0, -1);
        }

        if ($s === '' || preg_match('/^[0-9.,]+$/', $s) !== 1 || preg_match('/\d/', $s) !== 1) {
            throw new InvalidArgumentException(sprintf('Numero non valido: "%s"', $raw));
        }

        [$integerRaw, $fraction, $thousandsSeparator] = self::separate($s, $threeDigitGroupIsThousands);

        if ($thousandsSeparator !== null && $integerRaw !== '') {
            $groups = explode($thousandsSeparator, $integerRaw);
            foreach ($groups as $i => $group) {
                $valid = $i === 0 ? preg_match('/^\d{1,3}$/', $group) : preg_match('/^\d{3}$/', $group);
                if ($valid !== 1) {
                    throw new InvalidArgumentException(sprintf('Separatore delle migliaia non valido: "%s"', $raw));
                }
            }
            $integerRaw = implode('', $groups);
        }

        if (preg_match('/^\d*$/', $integerRaw) !== 1 || preg_match('/^\d*$/', $fraction) !== 1) {
            throw new InvalidArgumentException(sprintf('Numero non valido: "%s"', $raw));
        }

        $integer = ltrim($integerRaw, '0');
        $integer = $integer === '' ? '0' : $integer;
        if (strlen($integer) > self::MAX_INTEGER_DIGITS) {
            throw new InvalidArgumentException(sprintf('Numero troppo grande: "%s"', $raw));
        }

        return [$negative, $integer, $fraction];
    }

    /**
     * @return array{0: string, 1: string, 2: ?string} [parte intera grezza, decimali, separatore migliaia]
     */
    private static function separate(string $s, bool $threeDigitGroupIsThousands): array
    {
        $lastDot = strrpos($s, '.');
        $lastComma = strrpos($s, ',');

        if ($lastDot !== false && $lastComma !== false) {
            $decimalPos = max($lastDot, $lastComma);
            $thousands = $decimalPos === $lastDot ? ',' : '.';
            $fraction = substr($s, $decimalPos + 1);
            $integer = substr($s, 0, $decimalPos);
            if (str_contains($fraction, '.') || str_contains($fraction, ',') || str_contains($integer, $s[$decimalPos])) {
                throw new InvalidArgumentException(sprintf('Numero non valido: "%s"', $s));
            }

            return [$integer, $fraction, $thousands];
        }

        $separator = $lastDot !== false ? '.' : ($lastComma !== false ? ',' : null);
        if ($separator === null) {
            return [$s, '', null];
        }

        if (substr_count($s, $separator) > 1) {
            return [$s, '', $separator];
        }

        [$integer, $fraction] = explode($separator, $s, 2);
        $looksLikeThousands = strlen($fraction) === 3 && $integer !== '' && ltrim($integer, '0') !== '';
        if ($threeDigitGroupIsThousands && $looksLikeThousands) {
            return [$integer . $separator . $fraction, '', $separator];
        }

        return [$integer, $fraction, null];
    }

    private static function isNonZero(string $integer, string $fraction): bool
    {
        return $integer !== '0' || trim($fraction, '0') !== '';
    }
}
