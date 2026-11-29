<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit\Extraction;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReceiptLens\Extraction\DateNormalizer;

final class DateNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validDates(): iterable
    {
        yield 'ISO' => ['2024-03-05', '2024-03-05'];
        yield 'ISO con orario' => ['2024-03-05T10:30', '2024-03-05'];
        yield 'ISO con slash' => ['2024/3/5', '2024-03-05'];
        yield 'italiana GG/MM/AAAA, mai MM/GG' => ['05/03/2024', '2024-03-05'];
        yield 'italiana con trattini' => ['05-03-2024', '2024-03-05'];
        yield 'italiana con punti' => ['05.03.2024', '2024-03-05'];
        yield 'italiana senza zeri' => ['5/3/2024', '2024-03-05'];
        yield 'anno a due cifre' => ['05/03/24', '2024-03-05'];
        yield 'giorno > 12' => ['31/12/2023', '2023-12-31'];
        yield 'con orario attaccato' => ['15/03/2024 10:30', '2024-03-15'];
        yield 'con "ore"' => ['15/03/2024 ore 10.30', '2024-03-15'];
        yield 'bisestile' => ['29/02/2024', '2024-02-29'];
        yield 'mese abbreviato' => ['15 mar 2024', '2024-03-15'];
        yield 'mese esteso maiuscolo' => ['1 DICEMBRE 2023', '2023-12-01'];
        yield 'mese con trattini' => ['07-giu-24', '2024-06-07'];
        yield 'spazi attorno' => ['  05/03/2024 ', '2024-03-05'];
    }

    #[DataProvider('validDates')]
    public function testNormalizesValidDates(string $raw, string $expected): void
    {
        self::assertSame($expected, DateNormalizer::normalizeDate($raw)?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'null' => [null];
        yield 'vuota' => [''];
        yield '31 febbraio' => ['31/02/2024'];
        yield '29 febbraio non bisestile' => ['29/02/2023'];
        yield 'mese 13 (formato americano)' => ['12/13/2024'];
        yield 'mese inesistente' => ['15 foo 2024'];
        yield 'testo' => ['ieri'];
        yield 'anno troppo vecchio' => ['01/01/1900'];
        yield 'anno a tre cifre' => ['01/01/202'];
        yield 'solo orario' => ['10:30'];
    }

    #[DataProvider('invalidDates')]
    public function testRejectsInvalidDates(?string $raw): void
    {
        self::assertNull(DateNormalizer::normalizeDate($raw));
    }

    public function testDateHasNoTimeComponent(): void
    {
        self::assertSame('00:00:00', DateNormalizer::normalizeDate('05/03/2024 10:30')?->format('H:i:s'));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function times(): iterable
    {
        yield 'HH:MM' => ['08:07', '08:07'];
        yield 'H:MM' => ['8:07', '08:07'];
        yield 'con punto' => ['8.07', '08:07'];
        yield 'con secondi' => ['17:45:12', '17:45'];
        yield 'con h' => ['9h05', '09:05'];
        yield 'mezzanotte' => ['00:00', '00:00'];
        yield 'ora non valida' => ['25:00', null];
        yield 'minuti non validi' => ['12:60', null];
        yield 'secondi non validi' => ['12:00:61', null];
        yield 'testo' => ['mattina', null];
        yield 'senza minuti' => ['12', null];
    }

    #[DataProvider('times')]
    public function testNormalizesTimes(string $raw, ?string $expected): void
    {
        self::assertSame($expected, DateNormalizer::normalizeTime($raw));
    }
}
