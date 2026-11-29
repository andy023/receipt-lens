<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit\Domain;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReceiptLens\Domain\Money;

final class MoneyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function validAmounts(): iterable
    {
        // Formato italiano
        yield 'italiano con migliaia' => ['1.234,56', 123456];
        yield 'italiano semplice' => ['12,30', 1230];
        yield 'italiano milioni' => ['1.234.567,89', 123456789];
        yield 'mezzo euro italiano' => ['0,5', 50];
        yield 'solo decimali con virgola' => [',99', 99];
        // Formato internazionale
        yield 'internazionale con migliaia' => ['1,234.56', 123456];
        yield 'internazionale semplice' => ['12.30', 1230];
        yield 'mezzo euro internazionale' => ['0.5', 50];
        yield 'apostrofo svizzero' => ["1'234.50", 123450];
        // Ambiguità: 3 cifre dopo un solo separatore = migliaia
        yield 'mille con punto' => ['1.000', 100000];
        yield 'mille con virgola' => ['1,000', 100000];
        yield 'zero con tre decimali' => ['0,500', 50];
        yield 'migliaia ripetute senza decimali' => ['1.000.000', 100000000];
        // Interi e simboli
        yield 'intero' => ['12', 1200];
        yield 'euro prefisso con spazio' => ['€ 12,30', 1230];
        yield 'euro suffisso' => ['12,30 €', 1230];
        yield 'euro attaccato' => ['€12.30', 1230];
        yield 'codice EUR' => ['EUR 7,00', 700];
        yield 'spazio non separabile' => ["€\u{00A0}3,20", 320];
        yield 'zero' => ['0,00', 0];
        // Negativi (sconti)
        yield 'negativo prefisso' => ['-1,50', -150];
        yield 'negativo suffisso da scontrino' => ['1,50-', -150];
        yield 'negativo con euro' => ['-€ 2,00', -200];
        yield 'euro poi negativo' => ['€ -2,00', -200];
        yield 'negativo tra parentesi' => ['(3,40)', -340];
        yield 'meno tipografico' => ["\u{2212}0,70", -70];
        yield 'positivo esplicito' => ['+4,10', 410];
        yield 'negativo internazionale con migliaia' => ['-1,234.56', -123456];
        // Arrotondamento oltre i centesimi (half-up)
        yield 'arrotondamento per eccesso' => ['0,125', 13];
        yield 'arrotondamento per difetto' => ['2.344', 234400];
        yield 'quattro decimali' => ['1,2349', 123];
        yield 'negativo arrotondato' => ['-0,125', -13];
    }

    #[DataProvider('validAmounts')]
    public function testParsesValidAmounts(string $raw, int $expectedCents): void
    {
        $money = Money::parse($raw);

        self::assertSame($expectedCents, $money->cents);
        self::assertSame('EUR', $money->currency);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidAmounts(): iterable
    {
        yield 'vuoto' => [''];
        yield 'solo spazi' => ['   '];
        yield 'testo' => ['dodici'];
        yield 'solo valuta' => ['€'];
        yield 'solo separatori' => ['.,'];
        yield 'separatore decimale ripetuto' => ['12,3,4'];
        yield 'migliaia malformate' => ['1.23.456'];
        yield 'migliaia malformate con decimali' => ['12.34,56.78'];
        yield 'doppio segno' => ['--5'];
        yield 'lettere in mezzo' => ['12a,50'];
        yield 'troppo grande' => ['12345678901234567890'];
        yield 'migliaia nel gruppo decimale' => ['1,234.567.89'];
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsInvalidAmounts(string $raw): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::parse($raw);
    }

    public function testTryParseReturnsNullInsteadOfThrowing(): void
    {
        self::assertNull(Money::tryParse('abc'));
        self::assertNull(Money::tryParse(null));
        self::assertSame(1230, Money::tryParse('12,30')?->cents);
    }

    public function testKeepsCurrency(): void
    {
        self::assertSame('USD', Money::parse('$ 1,234.56', 'USD')->currency);
    }

    public function testRejectsInvalidCurrencyCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromCents(100, 'euro');
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function decimalStrings(): iterable
    {
        yield 'positivo' => [123456, '1234.56'];
        yield 'centesimi' => [5, '0.05'];
        yield 'negativo' => [-70, '-0.70'];
        yield 'negativo sotto euro' => [-5, '-0.05'];
        yield 'zero' => [0, '0.00'];
    }

    #[DataProvider('decimalStrings')]
    public function testFormatsAsDecimalString(int $cents, string $expected): void
    {
        $money = Money::fromCents($cents);

        self::assertSame($expected, $money->toDecimalString());
        self::assertSame('"' . $expected . '"', json_encode($money));
    }

    public function testNegativeZeroIsZero(): void
    {
        $money = Money::parse('-0,00');

        self::assertSame(0, $money->cents);
        self::assertFalse($money->isNegative());
        self::assertSame('0.00', $money->toDecimalString());
    }

    public function testEquality(): void
    {
        self::assertTrue(Money::parse('1.234,56')->equals(Money::parse('1,234.56')));
        self::assertFalse(Money::parse('1,00')->equals(Money::parse('1,00', 'USD')));
    }
}
