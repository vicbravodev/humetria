<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiBreakdown;
use DOMAttr;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Reads the rest of a CFDI the reader already took (investigación §5.a) without trusting it any more than the reader does:
 * a value that is not what the SAT's schema says (a code too long, an amount that is not one) reads as null, a line of
 * taxes of an unknown tax or factor is left out, and nothing here ever refuses the invoice. Federal taxes are those of the
 * Anexo 20 (c_Impuesto 001, 002, 003; c_TipoFactor), the local ones those of the complement Impuestos Locales, and the TUA
 * and other charges those of the complement Aerolíneas, which never add to the total.
 *
 * @phpstan-import-type Concept from CfdiBreakdown
 * @phpstan-import-type Tax from CfdiBreakdown
 * @phpstan-import-type Charge from CfdiBreakdown
 */
final class CfdiDetailReader
{
    public const string LOCAL_NAMESPACE = 'http://www.sat.gob.mx/implocal';

    public const string AIRLINE_NAMESPACE = 'http://www.sat.gob.mx/aerolineas';

    private const array TAXES = ['001' => 'isr', '002' => 'iva', '003' => 'ieps']; // @pest-mutate-ignore: RemoveArrayItem

    // @pest-mutate-ignore: RemoveArrayItem
    private const array FACTORS = ['Tasa' => 'rate', 'Cuota' => 'fee', 'Exento' => 'exempt'];

    /** `$path` binds `c` to the CFDI, `t` to the stamp, `l` to the local taxes and `a` to the airlines; `$issuedOn` is its date. */
    public static function read(DOMXPath $path, string $issuedOn): CfdiBreakdown
    {
        $value = fn (string $query): string => trim(self::elements($path, $query)[0]->nodeValue ?? '');
        $code = fn (string $query, int $length): ?string => preg_match('/^[0-9A-Za-z]{1,'.$length.'}$/', $value($query)) === 1 ? $value($query) : null;
        $cents = fn (string $query): ?int => self::cents($value($query));
        $millionths = fn (string $query): ?int => Pesos::toMillionths($value($query));
        $concepts = self::elements($path, '/c:Comprobante/c:Conceptos/c:Concepto');

        return new CfdiBreakdown(
            version: $value('/c:Comprobante/@Version') === '3.3' ? '3.3' : '4.0',
            issuedOn: $issuedOn,
            series: $code('/c:Comprobante/@Serie', 25),
            folio: $code('/c:Comprobante/@Folio', 40),
            subtotalCents: $cents('/c:Comprobante/@SubTotal'),
            discountCents: $cents('/c:Comprobante/@Descuento'),
            paymentForm: $code('/c:Comprobante/@FormaPago', 2),
            paymentMethod: $code('/c:Comprobante/@MetodoPago', 3),
            use: $code('/c:Comprobante/c:Receptor/@UsoCFDI', 4),
            receiverRegime: $code('/c:Comprobante/c:Receptor/@RegimenFiscalReceptor', 3),
            receiverPostalCode: $code('/c:Comprobante/c:Receptor/@DomicilioFiscalReceptor', 5),
            issuerRegime: $code('/c:Comprobante/c:Emisor/@RegimenFiscal', 3),
            export: $code('/c:Comprobante/@Exportacion', 2),
            placeOfIssue: $code('/c:Comprobante/@LugarExpedicion', 5),
            stampedAt: preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/', $value('/c:Comprobante/c:Complemento/t:TimbreFiscalDigital/@FechaTimbrado')) === 1 ? $value('/c:Comprobante/c:Complemento/t:TimbreFiscalDigital/@FechaTimbrado') : null,
            transferredCents: $cents('/c:Comprobante/c:Impuestos/@TotalImpuestosTrasladados'),
            withheldCents: $cents('/c:Comprobante/c:Impuestos/@TotalImpuestosRetenidos'),
            localTransferredCents: $cents('/c:Comprobante/c:Complemento/l:ImpuestosLocales/@TotaldeTraslados'),
            localWithheldCents: $cents('/c:Comprobante/c:Complemento/l:ImpuestosLocales/@TotaldeRetenciones'),
            tuaMicros: $millionths('/c:Comprobante/c:Complemento/a:Aerolineas/@TUA'),
            otherChargesMicros: $millionths('/c:Comprobante/c:Complemento/a:Aerolineas/a:OtrosCargos/@TotalCargos'),
            concepts: self::concepts($concepts),
            taxes: [...self::federal($path, $concepts), ...self::local($path)],
            charges: self::charges($path),
        );
    }

    /** An amount of the invoice to the cent: written with up to six decimals, rounded half up. */
    private static function cents(string $written): ?int
    {
        $millionths = Pesos::toMillionths($written);

        return $millionths === null ? null : Pesos::centsOf($millionths);
    }

    /**
     * The elements (or attributes) a query finds, in document order; anything else it finds is left out.
     *
     * @return list<DOMElement|DOMAttr>
     */
    private static function elements(DOMXPath $path, string $query, ?DOMElement $context = null): array
    {
        $found = [];

        foreach ($path->query($query, $context) ?: [] as $node) {
            if ($node instanceof DOMElement || $node instanceof DOMAttr) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * @param  list<DOMNode>  $nodes
     * @return list<Concept>
     */
    private static function concepts(array $nodes): array
    {
        $concepts = [];

        foreach ($nodes as $node) {
            // The concepts come from a query that names elements, so only elements come back: the check only narrows the
            // type, and no test can reach it.
            if (! $node instanceof DOMElement) {
                continue; // @pest-mutate-ignore: ContinueToBreak
            }

            $text = fn (string $name, int $length): ?string => trim($node->getAttribute($name)) === '' ? null : mb_substr(trim($node->getAttribute($name)), 0, $length);
            $concepts[] = [
                'key' => trim($node->getAttribute('ClaveProdServ')),
                'description' => $text('Descripcion', 1000) ?? '',
                'quantity' => Pesos::toMillionths($node->getAttribute('Cantidad')),
                'unit' => preg_match('/^[0-9A-Za-z]{1,3}$/', trim($node->getAttribute('ClaveUnidad'))) === 1 ? trim($node->getAttribute('ClaveUnidad')) : null,
                'unitValue' => Pesos::toMillionths($node->getAttribute('ValorUnitario')),
                'amount' => Pesos::toMillionths($node->getAttribute('Importe')) ?? 0,
                'discount' => Pesos::toMillionths($node->getAttribute('Descuento')),
                'taxObject' => preg_match('/^\d{2}$/', trim($node->getAttribute('ObjetoImp'))) === 1 ? trim($node->getAttribute('ObjetoImp')) : null,
                'identification' => $text('NoIdentificacion', 100),
            ];
        }

        return $concepts;
    }

    /**
     * The federal lines of the summary, then those of each concept, with its position among the concepts.
     *
     * @param  list<DOMNode>  $concepts
     * @return list<Tax>
     */
    private static function federal(DOMXPath $path, array $concepts): array
    {
        $taxes = [
            ...self::lines(self::elements($path, '/c:Comprobante/c:Impuestos/c:Traslados/c:Traslado'), 'summary', null, 'transferred'),
            ...self::lines(self::elements($path, '/c:Comprobante/c:Impuestos/c:Retenciones/c:Retencion'), 'summary', null, 'withheld'),
        ];

        foreach ($concepts as $index => $concept) {
            $context = $concept instanceof DOMElement ? $concept : null;
            $taxes = [
                ...$taxes,
                ...self::lines(self::elements($path, 'c:Impuestos/c:Traslados/c:Traslado', $context), 'concept', $index, 'transferred'),
                ...self::lines(self::elements($path, 'c:Impuestos/c:Retenciones/c:Retencion', $context), 'concept', $index, 'withheld'),
            ];
        }

        return $taxes;
    }

    /**
     * A retention of the summary says neither its factor nor its rate (Anexo 20): both are null. Any other line needs a
     * known factor.
     *
     * @param  list<DOMNode>  $nodes
     * @param  'summary'|'concept'  $scope
     * @param  'transferred'|'withheld'  $kind
     * @return list<Tax>
     */
    private static function lines(array $nodes, string $scope, ?int $concept, string $kind): array
    {
        $lines = [];

        foreach ($nodes as $node) {
            $tax = $node instanceof DOMElement ? self::TAXES[trim($node->getAttribute('Impuesto'))] ?? null : null;
            $factor = $node instanceof DOMElement ? self::FACTORS[trim($node->getAttribute('TipoFactor'))] ?? null : null;

            if (! $node instanceof DOMElement || $tax === null || ($factor === null && ($scope !== 'summary' || $kind !== 'withheld'))) {
                continue;
            }

            $lines[] = [
                'scope' => $scope,
                'concept' => $concept,
                'kind' => $kind,
                'tax' => $tax,
                'factor' => $factor,
                'rate' => Pesos::toMillionths($node->getAttribute('TasaOCuota')),
                'base' => Pesos::toMillionths($node->getAttribute('Base')),
                'amount' => Pesos::toMillionths($node->getAttribute('Importe')),
                'name' => null,
            ];
        }

        return $lines;
    }

    /**
     * Each local tax transferred, then each withheld, with its name as the issuer wrote it (free text, no catalog) and its
     * amount; one whose amount cannot be read is left out, since the amount is what counts, never the rate.
     *
     * @return list<Tax>
     */
    private static function local(DOMXPath $path): array
    {
        $lines = [];

        foreach (['transferred' => ['TrasladosLocales', 'ImpLocTrasladado', 'TasadeTraslado'], 'withheld' => ['RetencionesLocales', 'ImpLocRetenido', 'TasadeRetencion']] as $kind => [$element, $name, $rate]) {
            foreach (self::elements($path, "/c:Comprobante/c:Complemento/l:ImpuestosLocales/l:{$element}") as $node) {
                $amount = $node instanceof DOMElement ? Pesos::toMillionths($node->getAttribute('Importe')) : null;

                if (! $node instanceof DOMElement || $amount === null) {
                    continue;
                }

                $lines[] = [
                    'scope' => 'local',
                    'concept' => null,
                    'kind' => $kind,
                    'tax' => 'local',
                    'factor' => null,
                    'rate' => Pesos::toMillionths($node->getAttribute($rate)),
                    'base' => null,
                    'amount' => $amount,
                    'name' => trim($node->getAttribute($name)) === '' ? null : mb_substr(trim($node->getAttribute($name)), 0, 100),
                ];
            }
        }

        return $lines;
    }

    /** @return list<Charge> */
    private static function charges(DOMXPath $path): array
    {
        $charges = [];

        foreach (self::elements($path, '/c:Comprobante/c:Complemento/a:Aerolineas/a:OtrosCargos/a:Cargo') as $node) {
            $amount = $node instanceof DOMElement ? Pesos::toMillionths($node->getAttribute('Importe')) : null;

            if ($node instanceof DOMElement && $amount !== null && preg_match('/^[0-9A-Za-z]{1,8}$/', trim($node->getAttribute('CodigoCargo'))) === 1) {
                $charges[] = ['code' => trim($node->getAttribute('CodigoCargo')), 'amount' => $amount];
            }
        }

        return $charges;
    }
}
