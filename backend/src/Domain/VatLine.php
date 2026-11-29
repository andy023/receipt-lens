<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

use JsonSerializable;

final readonly class VatLine implements JsonSerializable
{
    /**
     * @param ?string $rate aliquota in percentuale come stringa decimale canonica ("22", "10", "4", "5.5")
     */
    public function __construct(
        public ?string $rate,
        public ?Money $taxableAmount,
        public ?Money $vatAmount,
    ) {
    }

    /**
     * @return array{rate: ?string, taxable_amount: ?Money, vat_amount: ?Money}
     */
    public function jsonSerialize(): array
    {
        return [
            'rate' => $this->rate,
            'taxable_amount' => $this->taxableAmount,
            'vat_amount' => $this->vatAmount,
        ];
    }
}
