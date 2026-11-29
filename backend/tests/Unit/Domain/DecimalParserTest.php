<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReceiptLens\Domain\DecimalParser;

final class DecimalParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function canonical(): iterable
    {
        yield 'italiano' => ['1.234,56', '1234.56'];
        yield 'internazionale' => ['1,234.56', '1234.56'];
        yield 'zeri iniziali' => ['007,10', '7.10'];
        yield 'mille' => ['1.000', '1000'];
        yield 'negativo' => ['-3,5', '-3.5'];
    }

    #[DataProvider('canonical')]
    public function testParse(string $raw, string $expected): void
    {
        self::assertSame($expected, DecimalParser::parse($raw));
    }

    /**
     * Quantità e aliquote: tre cifre dopo un solo separatore sono decimali.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function compact(): iterable
    {
        yield 'peso in kg italiano' => ['1,500', '1.5'];
        yield 'peso in kg internazionale' => ['0.350', '0.35'];
        yield 'intero con zeri' => ['2.000', '2'];
        yield 'aliquota' => ['22,00', '22'];
        yield 'aliquota decimale' => ['5,5', '5.5'];
        yield 'intero' => ['3', '3'];
    }

    #[DataProvider('compact')]
    public function testParseCompact(string $raw, string $expected): void
    {
        self::assertSame($expected, DecimalParser::parseCompact($raw));
    }
}
