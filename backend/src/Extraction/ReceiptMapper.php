<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use InvalidArgumentException;
use ReceiptLens\Domain\DecimalParser;
use ReceiptLens\Domain\DocumentType;
use ReceiptLens\Domain\LineItem;
use ReceiptLens\Domain\Money;
use ReceiptLens\Domain\PaymentMethod;
use ReceiptLens\Domain\ReceiptData;
use ReceiptLens\Domain\VatLine;

/**
 * Converte il JSON prodotto dal modello in ReceiptData.
 * Non lancia mai eccezioni per valori non interpretabili: li trasforma in null
 * e li registra nei warning.
 */
final class ReceiptMapper
{
    /** Valori testuali che il modello usa a volte al posto di null. */
    private const NULL_LIKE = ['', 'null', 'n/a', 'n/d', 'nd', 'none', '-', '--', 'non disponibile', 'non leggibile'];

    private const CURRENCY_SYMBOLS = ['€' => 'EUR', 'EURO' => 'EUR', '$' => 'USD', '£' => 'GBP'];

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(private readonly string $defaultCurrency = 'EUR')
    {
    }

    /**
     * @param array<mixed> $json
     */
    public function map(array $json): ReceiptData
    {
        $this->warnings = [];

        $currency = $this->currency($json['currency'] ?? null);
        $moneyCurrency = $currency ?? $this->defaultCurrency;

        $data = new ReceiptData(
            vendorName: $this->text($json, 'vendor_name'),
            vendorVatNumber: $this->identifier($json, 'vendor_vat_number'),
            vendorTaxCode: $this->identifier($json, 'vendor_tax_code'),
            vendorAddress: $this->text($json, 'vendor_address'),
            documentType: $this->enum($json, 'document_type', DocumentType::class),
            documentNumber: $this->text($json, 'document_number'),
            receiptDate: $this->date($json),
            receiptTime: $this->time($json),
            currency: $currency,
            subtotal: $this->money($json['subtotal'] ?? null, 'subtotal', $moneyCurrency),
            total: $this->money($json['total'] ?? null, 'total', $moneyCurrency),
            vatLines: $this->vatLines($json['vat_lines'] ?? null, $moneyCurrency),
            paymentMethod: $this->enum($json, 'payment_method', PaymentMethod::class),
            lineItems: $this->lineItems($json['line_items'] ?? null, $moneyCurrency),
            warnings: $this->warnings,
        );

        $this->warnings = [];

        return $data;
    }

    /**
     * @param array<mixed> $json
     */
    private function text(array $json, string $field): ?string
    {
        return $this->stringValue($json[$field] ?? null, $field);
    }

    /**
     * P.IVA / codice fiscale: maiuscolo, senza spazi. La validazione formale è demandata ai validatori.
     *
     * @param array<mixed> $json
     */
    private function identifier(array $json, string $field): ?string
    {
        $value = $this->stringValue($json[$field] ?? null, $field);
        if ($value === null) {
            return null;
        }
        $value = strtoupper((string) preg_replace('/\s+/u', '', $value));
        $value = (string) preg_replace('/^(P\.?IVA|C\.?F\.?|PARTITAIVA|CODICEFISCALE)[:.]?/', '', $value);

        return $value === '' ? null : $value;
    }

    /**
     * @template T of DocumentType|PaymentMethod
     *
     * @param array<mixed> $json
     * @param class-string<T> $enumClass
     *
     * @return T|null
     */
    private function enum(array $json, string $field, string $enumClass): DocumentType|PaymentMethod|null
    {
        $value = $this->stringValue($json[$field] ?? null, $field);
        if ($value === null) {
            return null;
        }
        $normalized = (string) preg_replace('/[\s-]+/', '_', mb_strtolower($value));
        $case = $enumClass::tryFrom($normalized);
        if ($case === null) {
            $this->warn($field, sprintf('valore "%s" non ammesso', $value));
        }

        return $case;
    }

    /**
     * @param array<mixed> $json
     */
    private function date(array $json): ?\DateTimeImmutable
    {
        $raw = $this->stringValue($json['receipt_date'] ?? null, 'receipt_date');
        $date = DateNormalizer::normalizeDate($raw);
        if ($raw !== null && $date === null) {
            $this->warn('receipt_date', sprintf('data non valida "%s"', $raw));
        }

        return $date;
    }

    /**
     * @param array<mixed> $json
     */
    private function time(array $json): ?string
    {
        $raw = $this->stringValue($json['receipt_time'] ?? null, 'receipt_time');
        $time = DateNormalizer::normalizeTime($raw);
        if ($raw !== null && $time === null) {
            $this->warn('receipt_time', sprintf('orario non valido "%s"', $raw));
        }

        return $time;
    }

    private function currency(mixed $value): ?string
    {
        $raw = $this->stringValue($value, 'currency');
        if ($raw === null) {
            return null;
        }
        $code = strtoupper($raw);
        $code = self::CURRENCY_SYMBOLS[$code] ?? $code;
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            $this->warn('currency', sprintf('codice ISO 4217 non valido "%s"', $raw));

            return null;
        }

        return $code;
    }

    private function money(mixed $value, string $path, string $currency): ?Money
    {
        $raw = $this->numericString($value, $path);
        if ($raw === null) {
            return null;
        }
        $money = Money::tryParse($raw, $currency);
        if ($money === null) {
            $this->warn($path, sprintf('importo non interpretabile "%s"', $raw));
        }

        return $money;
    }

    private function decimal(mixed $value, string $path, bool $stripPercent = false): ?string
    {
        $raw = $this->numericString($value, $path);
        if ($raw === null) {
            return null;
        }
        $candidate = $stripPercent ? trim(str_replace('%', '', $raw)) : $raw;
        try {
            return DecimalParser::parseCompact($candidate, false);
        } catch (InvalidArgumentException) {
            $this->warn($path, sprintf('numero non interpretabile "%s"', $raw));

            return null;
        }
    }

    /**
     * @return list<VatLine>
     */
    private function vatLines(mixed $value, string $currency): array
    {
        $lines = [];
        foreach ($this->list($value, 'vat_lines') as $i => $row) {
            $path = sprintf('vat_lines[%d]', $i);
            if (!is_array($row)) {
                $this->warn($path, 'elemento non valido, ignorato');
                continue;
            }
            $line = new VatLine(
                rate: $this->decimal($row['rate'] ?? null, $path . '.rate', true),
                taxableAmount: $this->money($row['taxable_amount'] ?? null, $path . '.taxable_amount', $currency),
                vatAmount: $this->money($row['vat_amount'] ?? null, $path . '.vat_amount', $currency),
            );
            if ($line->rate === null && $line->taxableAmount === null && $line->vatAmount === null) {
                continue;
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * @return list<LineItem>
     */
    private function lineItems(mixed $value, string $currency): array
    {
        $items = [];
        foreach ($this->list($value, 'line_items') as $i => $row) {
            $path = sprintf('line_items[%d]', $i);
            if (!is_array($row)) {
                $this->warn($path, 'elemento non valido, ignorato');
                continue;
            }
            $item = new LineItem(
                description: $this->stringValue($row['description'] ?? null, $path . '.description'),
                quantity: $this->decimal($row['quantity'] ?? null, $path . '.quantity'),
                unitPrice: $this->money($row['unit_price'] ?? null, $path . '.unit_price', $currency),
                amount: $this->money($row['amount'] ?? null, $path . '.amount', $currency),
            );
            if ($item->description === null && $item->quantity === null && $item->unitPrice === null && $item->amount === null) {
                continue;
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $path): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            $this->warn($path, 'atteso un array, valore ignorato');

            return [];
        }

        return $value;
    }

    private function stringValue(mixed $value, string $path): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            $this->warn($path, sprintf('atteso testo, trovato %s', get_debug_type($value)));

            return null;
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return in_array(mb_strtolower($value), self::NULL_LIKE, true) ? null : $value;
    }

    /**
     * Accetta stringhe (formato previsto) e, per tolleranza, numeri JSON.
     * I float vengono riconvertiti con la rappresentazione JSON più breve, senza aritmetica.
     */
    private function numericString(mixed $value, string $path): ?string
    {
        if (is_float($value)) {
            $this->warn($path, 'importo restituito come numero anziché stringa');

            return (string) json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
        }

        return $this->stringValue($value, $path);
    }

    private function warn(string $path, string $message): void
    {
        $this->warnings[] = sprintf('%s: %s', $path, $message);
    }
}
