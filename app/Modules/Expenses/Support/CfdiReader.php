<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Reads an uploaded CFDI (4.0 or 3.3) without trusting it: no DOCTYPE, so no entity is ever expanded nor a file or URL
 * fetched; no network; a size limit before parsing; and libxml errors kept internal, so broken XML is a refusal, never
 * a PHP warning.
 */
final class CfdiReader
{
    private const array CFDI_NAMESPACES = ['http://www.sat.gob.mx/cfd/4', 'http://www.sat.gob.mx/cfd/3']; // @pest-mutate-ignore: RemoveArrayItem

    private const string STAMP_NAMESPACE = 'http://www.sat.gob.mx/TimbreFiscalDigital';

    /** The UUID goes to the SAT and is the key a company never uses twice: only the canonical 8-4-4-4-12 form. */
    private const string UUID = '/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/';

    /** A company (3 letters) or a person (4), the date it was registered, and its 3 characters of homoclave. */
    private const string RFC = '/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u';

    /** @throws UnreadableCfdi */
    public static function read(string $xml): CfdiFacts
    {
        if (strlen($xml) > config()->integer('expenses.max_xml_kb') * 1024) {
            throw new UnreadableCfdi('too_large');
        }

        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new UnreadableCfdi('doctype');
        }

        $path = self::parse($xml);
        $value = fn (string $query): string => self::values($path, $query)[0] ?? '';

        if ($value('/c:Comprobante/@TipoDeComprobante') !== 'I') {
            throw new UnreadableCfdi('not_income');
        }

        $stamps = $path->evaluate('count(/c:Comprobante/c:Complemento/t:TimbreFiscalDigital)');

        if ($stamps === 0.0) {
            throw new UnreadableCfdi('no_stamp');
        }

        // Gastos is national: every amount is in pesos, so a CFDI in another currency is not a receipt here.
        if ($value('/c:Comprobante/@Moneda') !== 'MXN') {
            throw new UnreadableCfdi('not_mxn');
        }

        $uuid = mb_strtoupper($value('/c:Comprobante/c:Complemento/t:TimbreFiscalDigital/@UUID'));
        $issuer = mb_strtoupper($value('/c:Comprobante/c:Emisor/@Rfc'));
        $receiver = mb_strtoupper($value('/c:Comprobante/c:Receptor/@Rfc'));
        $total = Pesos::toCents($value('/c:Comprobante/@Total'));
        $date = substr($value('/c:Comprobante/@Fecha'), 0, 10);

        if ($stamps !== 1.0 || preg_match(self::UUID, $uuid) !== 1 || preg_match(self::RFC, $issuer) !== 1 || preg_match(self::RFC, $receiver) !== 1
            || $total === null || ! CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d')) {
            throw new UnreadableCfdi('not_cfdi');
        }

        $name = $value('/c:Comprobante/c:Emisor/@Nombre');

        return new CfdiFacts($uuid, $issuer, $receiver, $total, CarbonImmutable::parse($date), self::concepts($path), $name === '' ? null : $name, CfdiDetailReader::read($path, $date));
    }

    /**
     * Each concept's key with its Importe in millionths of a peso, both of the same node; an Importe that is not an amount
     * of up to six decimals reads as zero, since it only ranks the concepts to suggest a category.
     *
     * @return list<array{key: string, amount: int}>
     */
    private static function concepts(DOMXPath $path): array
    {
        $concepts = [];

        foreach ($path->query('/c:Comprobante/c:Conceptos/c:Concepto') ?: [] as $node) {
            // The query names elements, so only elements come back: the check only narrows the type, and no test can reach it.
            if (! $node instanceof DOMElement) {
                continue; // @pest-mutate-ignore: ContinueToBreak
            }

            $concepts[] = ['key' => trim($node->getAttribute('ClaveProdServ')), 'amount' => Pesos::toMillionths($node->getAttribute('Importe')) ?? 0];
        }

        return $concepts;
    }

    /**
     * The trimmed text of every node the query finds, in document order.
     *
     * @return list<string>
     */
    private static function values(DOMXPath $path, string $query): array
    {
        $values = [];

        foreach ($path->query($query) ?: [] as $node) {
            $values[] = trim($node->nodeValue ?? '');
        }

        return $values;
    }

    /** The XPath over a CFDI root, with `c` bound to its version's namespace, `t` to the stamp's, `l` to the local taxes' and `a` to the airlines'. */
    private static function parse(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $internal = libxml_use_internal_errors(true);
        // LIBXML_NONET only: never LIBXML_NOENT nor LIBXML_DTDLOAD, which would expand entities or load a DTD.
        $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($internal);

        // A DOCTYPE the text check could not see (another encoding) still shows up once parsed.
        if ($loaded && $document->doctype !== null) {
            throw new UnreadableCfdi('doctype');
        }

        $root = $document->documentElement;

        if (! $loaded || $root === null || $root->localName !== 'Comprobante' || ! in_array($root->namespaceURI, self::CFDI_NAMESPACES, true)) {
            throw new UnreadableCfdi('not_cfdi');
        }

        $path = new DOMXPath($document);
        $path->registerNamespace('c', (string) $root->namespaceURI);
        $path->registerNamespace('t', self::STAMP_NAMESPACE);
        $path->registerNamespace('l', CfdiDetailReader::LOCAL_NAMESPACE);
        $path->registerNamespace('a', CfdiDetailReader::AIRLINE_NAMESPACE);

        return $path;
    }
}
