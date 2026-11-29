<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

enum PaymentMethod: string
{
    case Contanti = 'contanti';
    case Carta = 'carta';
    case Altro = 'altro';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
