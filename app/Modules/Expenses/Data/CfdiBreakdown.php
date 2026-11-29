<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Data;

/**
 * Everything else a CFDI says that helps accounting (investigación §5.a): its head, every line of its taxes (the summary of
 * the invoice, each concept's and the local ones) and its concepts, and the airline complement. Read as the XML writes it,
 * never recalculated: amounts of the invoice in cents; of a concept, a line of taxes or a charge in millionths of a peso;
 * a rate or a fee in millionths (0.160000 is 160000). A local rate is kept as the issuer wrote it (3.50 or 0.03), and the
 * base of a fee (factor `fee`) may not be money. Null is what the invoice does not say, or says so that it cannot be read.
 *
 * @phpstan-type Concept array{key: string, description: string, quantity: int|null, unit: string|null, unitValue: int|null, amount: int, discount: int|null, taxObject: string|null, identification: string|null}
 * @phpstan-type Tax array{scope: 'summary'|'concept'|'local', concept: int|null, kind: 'transferred'|'withheld', tax: 'isr'|'iva'|'ieps'|'local', factor: 'rate'|'fee'|'exempt'|null, rate: int|null, base: int|null, amount: int|null, name: string|null}
 * @phpstan-type Charge array{code: string, amount: int}
 * @phpstan-type Stored array{version: string, issuedOn: string, series: string|null, folio: string|null, subtotalCents: int|null, discountCents: int|null, paymentForm: string|null, paymentMethod: string|null, use: string|null, receiverRegime: string|null, receiverPostalCode: string|null, issuerRegime: string|null, export: string|null, placeOfIssue: string|null, stampedAt: string|null, transferredCents: int|null, withheldCents: int|null, localTransferredCents: int|null, localWithheldCents: int|null, tuaMicros: int|null, otherChargesMicros: int|null, concepts: list<Concept>, taxes: list<Tax>, charges: list<Charge>}
 */
final readonly class CfdiBreakdown
{
    /**
     * @param  list<Concept>  $concepts  in the order of the invoice; a line of taxes of a concept says its position
     * @param  list<Tax>  $taxes  the summary first, then each concept's, then the local ones
     * @param  list<Charge>  $charges  the other charges of an airline, with their IATA code
     */
    public function __construct(
        public string $version,
        public string $issuedOn,
        public ?string $series,
        public ?string $folio,
        public ?int $subtotalCents,
        public ?int $discountCents,
        public ?string $paymentForm,
        public ?string $paymentMethod,
        public ?string $use,
        public ?string $receiverRegime,
        public ?string $receiverPostalCode,
        public ?string $issuerRegime,
        public ?string $export,
        public ?string $placeOfIssue,
        public ?string $stampedAt,
        public ?int $transferredCents,
        public ?int $withheldCents,
        public ?int $localTransferredCents,
        public ?int $localWithheldCents,
        public ?int $tuaMicros,
        public ?int $otherChargesMicros,
        public array $concepts,
        public array $taxes,
        public array $charges,
    ) {}

    /** @param  Stored  $stored */
    public static function fromArray(array $stored): self
    {
        return new self(...$stored);
    }

    /** @return Stored */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'issuedOn' => $this->issuedOn,
            'series' => $this->series,
            'folio' => $this->folio,
            'subtotalCents' => $this->subtotalCents,
            'discountCents' => $this->discountCents,
            'paymentForm' => $this->paymentForm,
            'paymentMethod' => $this->paymentMethod,
            'use' => $this->use,
            'receiverRegime' => $this->receiverRegime,
            'receiverPostalCode' => $this->receiverPostalCode,
            'issuerRegime' => $this->issuerRegime,
            'export' => $this->export,
            'placeOfIssue' => $this->placeOfIssue,
            'stampedAt' => $this->stampedAt,
            'transferredCents' => $this->transferredCents,
            'withheldCents' => $this->withheldCents,
            'localTransferredCents' => $this->localTransferredCents,
            'localWithheldCents' => $this->localWithheldCents,
            'tuaMicros' => $this->tuaMicros,
            'otherChargesMicros' => $this->otherChargesMicros,
            'concepts' => $this->concepts,
            'taxes' => $this->taxes,
            'charges' => $this->charges,
        ];
    }
}
