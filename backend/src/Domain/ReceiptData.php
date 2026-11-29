<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

use DateTimeImmutable;
use JsonSerializable;

/**
 * Dati strutturati estratti da una ricevuta. Ogni campo non leggibile è null.
 */
final readonly class ReceiptData implements JsonSerializable
{
    /**
     * @param list<VatLine> $vatLines
     * @param list<LineItem> $lineItems
     * @param list<string> $warnings valori scartati o normalizzati durante il mapping
     */
    public function __construct(
        public ?string $vendorName = null,
        public ?string $vendorVatNumber = null,
        public ?string $vendorTaxCode = null,
        public ?string $vendorAddress = null,
        public ?DocumentType $documentType = null,
        public ?string $documentNumber = null,
        public ?DateTimeImmutable $receiptDate = null,
        public ?string $receiptTime = null,
        public ?string $currency = null,
        public ?Money $subtotal = null,
        public ?Money $total = null,
        public array $vatLines = [],
        public ?PaymentMethod $paymentMethod = null,
        public array $lineItems = [],
        public array $warnings = [],
        public ?ExtractionMetadata $metadata = null,
    ) {
    }

    public function withMetadata(ExtractionMetadata $metadata): self
    {
        return new self(
            $this->vendorName,
            $this->vendorVatNumber,
            $this->vendorTaxCode,
            $this->vendorAddress,
            $this->documentType,
            $this->documentNumber,
            $this->receiptDate,
            $this->receiptTime,
            $this->currency,
            $this->subtotal,
            $this->total,
            $this->vatLines,
            $this->paymentMethod,
            $this->lineItems,
            $this->warnings,
            $metadata,
        );
    }

    /**
     * Solo i campi estratti, con la stessa forma dello schema di output.
     *
     * @return array<string, mixed>
     */
    public function fieldsToArray(): array
    {
        return [
            'vendor_name' => $this->vendorName,
            'vendor_vat_number' => $this->vendorVatNumber,
            'vendor_tax_code' => $this->vendorTaxCode,
            'vendor_address' => $this->vendorAddress,
            'document_type' => $this->documentType?->value,
            'document_number' => $this->documentNumber,
            'receipt_date' => $this->receiptDate?->format('Y-m-d'),
            'receipt_time' => $this->receiptTime,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal?->toDecimalString(),
            'total' => $this->total?->toDecimalString(),
            'vat_lines' => array_map(static fn (VatLine $l): array => $l->jsonSerialize(), $this->vatLines),
            'payment_method' => $this->paymentMethod?->value,
            'line_items' => array_map(static fn (LineItem $i): array => $i->jsonSerialize(), $this->lineItems),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'data' => $this->fieldsToArray(),
            'warnings' => $this->warnings,
            'metadata' => $this->metadata,
        ];
    }
}
