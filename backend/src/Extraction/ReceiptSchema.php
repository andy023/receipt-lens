<?php

declare(strict_types=1);

namespace ReceiptLens\Extraction;

use ReceiptLens\Domain\DocumentType;
use ReceiptLens\Domain\PaymentMethod;

/**
 * JSON Schema dell'output richiesto al modello (structured output di Ollama).
 * Ispirato ai campi di AWS Textract AnalyzeExpense. Tutti i campi sono nullable
 * e gli importi sono stringhe, per non perdere precisione.
 */
final class ReceiptSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        $string = ['type' => ['string', 'null']];

        $vatLine = [
            'type' => 'object',
            'properties' => [
                'rate' => $string,
                'taxable_amount' => $string,
                'vat_amount' => $string,
            ],
            'required' => ['rate', 'taxable_amount', 'vat_amount'],
        ];

        $lineItem = [
            'type' => 'object',
            'properties' => [
                'description' => $string,
                'quantity' => $string,
                'unit_price' => $string,
                'amount' => $string,
            ],
            'required' => ['description', 'quantity', 'unit_price', 'amount'],
        ];

        $properties = [
            'vendor_name' => $string,
            'vendor_vat_number' => $string,
            'vendor_tax_code' => $string,
            'vendor_address' => $string,
            'document_type' => ['type' => ['string', 'null'], 'enum' => [...DocumentType::values(), null]],
            'document_number' => $string,
            'receipt_date' => $string,
            'receipt_time' => $string,
            'currency' => $string,
            'subtotal' => $string,
            'total' => $string,
            'vat_lines' => ['type' => ['array', 'null'], 'items' => $vatLine],
            'payment_method' => ['type' => ['string', 'null'], 'enum' => [...PaymentMethod::values(), null]],
            'line_items' => ['type' => ['array', 'null'], 'items' => $lineItem],
        ];

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
        ];
    }
}
