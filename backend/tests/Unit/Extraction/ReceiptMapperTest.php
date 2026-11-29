<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit\Extraction;

use PHPUnit\Framework\TestCase;
use ReceiptLens\Domain\DocumentType;
use ReceiptLens\Domain\PaymentMethod;
use ReceiptLens\Domain\ReceiptData;
use ReceiptLens\Extraction\ReceiptMapper;

final class ReceiptMapperTest extends TestCase
{
    private function mapFixture(string $name): ReceiptData
    {
        $json = json_decode(
            (string) file_get_contents(__DIR__ . '/../../fixtures/model/' . $name . '.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($json);

        return (new ReceiptMapper())->map($json);
    }

    public function testMapsCompleteItalianReceipt(): void
    {
        $data = $this->mapFixture('documento_commerciale_completo');

        self::assertSame('BAR PASTICCERIA ESEMPIO SNC', $data->vendorName);
        self::assertSame('IT01234567890', $data->vendorVatNumber);
        self::assertSame('01234567890', $data->vendorTaxCode);
        self::assertSame(DocumentType::DocumentoCommerciale, $data->documentType);
        self::assertSame('0012-0345', $data->documentNumber);
        self::assertSame('2024-03-05', $data->receiptDate?->format('Y-m-d'));
        self::assertSame('08:07', $data->receiptTime);
        self::assertSame('EUR', $data->currency);
        self::assertNull($data->subtotal);
        self::assertSame(1850, $data->total?->cents);
        self::assertSame(PaymentMethod::Contanti, $data->paymentMethod);

        self::assertCount(2, $data->vatLines);
        self::assertSame('10', $data->vatLines[0]->rate);
        self::assertSame(1227, $data->vatLines[0]->taxableAmount?->cents);
        self::assertSame(123, $data->vatLines[0]->vatAmount?->cents);
        self::assertSame('22', $data->vatLines[1]->rate);

        self::assertCount(5, $data->lineItems);
        self::assertSame('CAPPUCCINO', $data->lineItems[0]->description);
        self::assertSame('2', $data->lineItems[0]->quantity);
        self::assertSame(150, $data->lineItems[0]->unitPrice?->cents);
        self::assertNull($data->lineItems[1]->quantity);
        self::assertSame('0.35', $data->lineItems[2]->quantity, 'quantità in kg: "0,350" non è 350');
        self::assertSame(980, $data->lineItems[2]->amount?->cents);
        self::assertSame(-70, $data->lineItems[4]->amount?->cents, 'sconto negativo');

        self::assertSame([], $data->warnings);
    }

    public function testMapsMixedFormatsInvoice(): void
    {
        $data = $this->mapFixture('fattura_formati_misti');

        self::assertSame('09876543210', $data->vendorVatNumber, 'etichetta "P.IVA" rimossa');
        self::assertSame('RSSMRA80A01H501U', $data->vendorTaxCode);
        self::assertSame('Corso Italia 25, 20100 Milano', $data->vendorAddress, 'spazi e a capo compattati');
        self::assertSame(DocumentType::Fattura, $data->documentType, 'enum case-insensitive');
        self::assertSame('2024-12-31', $data->receiptDate?->format('Y-m-d'));
        self::assertSame('17:45', $data->receiptTime);
        self::assertSame('EUR', $data->currency, '"€" → EUR');
        self::assertSame(123456, $data->subtotal?->cents, 'formato italiano');
        self::assertSame(150616, $data->total?->cents, 'formato internazionale con simbolo');
        self::assertSame(27160, $data->vatLines[0]->vatAmount?->cents);
        self::assertSame(PaymentMethod::Carta, $data->paymentMethod);
        self::assertSame(100000, $data->lineItems[0]->unitPrice?->cents, '"1.000" = mille');
        self::assertSame(7819, $data->lineItems[1]->unitPrice?->cents, 'numero JSON accettato');

        self::assertSame(['line_items[1].unit_price: importo restituito come numero anziché stringa'], $data->warnings);
    }

    public function testInvalidValuesBecomeNullWithWarnings(): void
    {
        $data = $this->mapFixture('risposta_sporca');

        self::assertNull($data->vendorName, '"N/D" equivale a null');
        self::assertNull($data->vendorVatNumber, 'stringa vuota = null');
        self::assertNull($data->vendorAddress);
        self::assertNull($data->documentType);
        self::assertNull($data->receiptDate);
        self::assertNull($data->receiptTime);
        self::assertNull($data->currency);
        self::assertNull($data->subtotal);
        self::assertNull($data->total);
        self::assertNull($data->paymentMethod);
        self::assertSame([], $data->vatLines);

        self::assertCount(1, $data->lineItems, 'righe non strutturate o vuote scartate');
        self::assertSame('PANE', $data->lineItems[0]->description);
        self::assertNull($data->lineItems[0]->quantity);
        self::assertNull($data->lineItems[0]->unitPrice);
        self::assertSame(250, $data->lineItems[0]->amount?->cents);

        // La valuta viene letta per prima perché serve a costruire gli importi.
        self::assertSame([
            'currency: codice ISO 4217 non valido "EURO€"',
            'vendor_address: atteso testo, trovato float',
            'document_type: valore "bolla" non ammesso',
            'receipt_date: data non valida "31/02/2024"',
            'receipt_time: orario non valido "25:61"',
            'subtotal: importo non interpretabile "dodici"',
            'total: importo non interpretabile "12,3,4"',
            'vat_lines: atteso un array, valore ignorato',
            'payment_method: valore "satispay" non ammesso',
            'line_items[0]: elemento non valido, ignorato',
            'line_items[2].quantity: numero non interpretabile "uno"',
            'line_items[2].unit_price: importo non interpretabile "abc"',
        ], $data->warnings);
    }

    public function testAllNullResponse(): void
    {
        $data = $this->mapFixture('tutto_null');

        self::assertEquals(new ReceiptData(), $data);
    }

    public function testMissingKeysAreNull(): void
    {
        $data = (new ReceiptMapper())->map(['total' => '9,90']);

        self::assertSame(990, $data->total?->cents);
        self::assertNull($data->vendorName);
        self::assertSame([], $data->warnings);
    }

    public function testDefaultCurrencyIsUsedForAmountsButNotReported(): void
    {
        $data = (new ReceiptMapper('CHF'))->map(['total' => '10.00', 'currency' => null]);

        self::assertNull($data->currency, 'la valuta non viene inventata');
        self::assertSame('CHF', $data->total?->currency);
    }

    public function testMapperIsStatelessBetweenCalls(): void
    {
        $mapper = new ReceiptMapper();
        $mapper->map(['total' => 'xyz']);

        self::assertSame([], $mapper->map(['total' => '1,00'])->warnings);
    }

    public function testSerializesWithSchemaShape(): void
    {
        $data = $this->mapFixture('documento_commerciale_completo');
        $fields = $data->fieldsToArray();

        self::assertSame('2024-03-05', $fields['receipt_date']);
        self::assertSame('18.50', $fields['total']);
        self::assertSame('documento_commerciale', $fields['document_type']);
        $json = json_decode((string) json_encode($fields), true);
        self::assertIsArray($json);
        self::assertSame(['rate' => '10', 'taxable_amount' => '12.27', 'vat_amount' => '1.23'], $json['vat_lines'][0]);
        self::assertSame('-0.70', $json['line_items'][4]['amount']);
    }
}
