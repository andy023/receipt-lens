<?php

declare(strict_types=1);

namespace ReceiptLens\Domain;

enum DocumentType: string
{
    case Scontrino = 'scontrino';
    case DocumentoCommerciale = 'documento_commerciale';
    case Fattura = 'fattura';
    case Ricevuta = 'ricevuta';
    case Altro = 'altro';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
