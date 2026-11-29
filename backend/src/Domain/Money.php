<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Importo monetario in centesimi interi. Mai float.
 */
final readonly class Money implements JsonSerializable
{
    public function __construct(
        public int $cents,
        public string $currency = 'EUR',
    ) {
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException(sprintf('Codice valuta ISO 4217 non valido: "%s"', $currency));
        }
    }

    public static function fromCents(int $cents, string $currency = 'EUR'): self
    {
        return new self($cents, $currency);
    }

    /**
     * Interpreta importi come "1.234,56", "1,234.56", "€ 12,30", "-1,50", "1,00-", "0,5".
     * Oltre i centesimi arrotonda half-up ("0,125" → 13 centesimi).
     *
     * @throws InvalidArgumentException
     */
    public static function parse(string $raw, string $currency = 'EUR'): self
    {
        [$negative, $integer, $fraction] = DecimalParser::split($raw, true);

        $fraction = str_pad($fraction, 3, '0');
        $cents = (int) $integer * 100 + (int) substr($fraction, 0, 2);
        if ((int) $fraction[2] >= 5) {
            $cents++;
        }

        return new self($negative ? -$cents : $cents, $currency);
    }

    public static function tryParse(?string $raw, string $currency = 'EUR'): ?self
    {
        if ($raw === null) {
            return null;
        }

        try {
            return self::parse($raw, $currency);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents && $this->currency === $other->currency;
    }

    /**
     * "1234.56", "-0.50".
     */
    public function toDecimalString(): string
    {
        $abs = abs($this->cents);

        return sprintf('%s%d.%02d', $this->cents < 0 ? '-' : '', intdiv($abs, 100), $abs % 100);
    }

    public function jsonSerialize(): string
    {
        return $this->toDecimalString();
    }
}
