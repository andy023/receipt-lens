<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

use JsonSerializable;

final readonly class LineItem implements JsonSerializable
{
    /**
     * @param ?string $quantity quantità come stringa decimale canonica ("2", "0.35")
     */
    public function __construct(
        public ?string $description,
        public ?string $quantity,
        public ?Money $unitPrice,
        public ?Money $amount,
    ) {
    }

    /**
     * @return array{description: ?string, quantity: ?string, unit_price: ?Money, amount: ?Money}
     */
    public function jsonSerialize(): array
    {
        return [
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice,
            'amount' => $this->amount,
        ];
    }
}
