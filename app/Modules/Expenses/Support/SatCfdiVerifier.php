<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Contracts\CfdiVerifier;
use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Data\CfdiVerdict;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The SAT's ConsultaCFDIService (SOAP, operation `Consulta`), asked with the printed expression of the invoice: issuer,
 * receiver, total to exactly two decimals and UUID. Its answer is read as CfdiReader reads an invoice: no DOCTYPE, no
 * network, errors kept internal. A timeout, an HTTP error or anything it cannot read is `unavailable`.
 */
final class SatCfdiVerifier implements CfdiVerifier
{
    private const string ANSWER_NAMESPACE = 'http://schemas.datacontract.org/2004/07/Sat.Cfdi.Negocio.ConsultaCfdi.Servicio';

    // @pest-mutate-ignore: RemoveArrayItem
    private const array STATES = ['Vigente' => 'valid', 'Cancelado' => 'cancelled', 'No Encontrado' => 'not_found'];

    public function verify(CfdiFacts $facts): CfdiVerdict
    {
        try {
            $response = Http::withHeaders(['SOAPAction' => 'http://tempuri.org/IConsultaCFDIService/Consulta'])
                ->timeout(config()->integer('expenses.sat_timeout_seconds'))
                ->withBody($this->envelope($facts), 'text/xml; charset=utf-8')
                ->post(config()->string('expenses.sat_url'));
        } catch (ConnectionException) {
            return new CfdiVerdict('unavailable');
        }

        return new CfdiVerdict($response->successful() ? $this->state($response->body()) : 'unavailable');
    }

    private function envelope(CfdiFacts $facts): string
    {
        // From integers, never a float: 1040320 cents is 10403.20.
        $total = sprintf('%d.%02d', intdiv($facts->totalCents, 100), $facts->totalCents % 100);
        $expression = htmlspecialchars("?re={$facts->issuerRfc}&rr={$facts->receiverRfc}&tt={$total}&id={$facts->uuid}", ENT_XML1);

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tem="http://tempuri.org/">'
            ."<soapenv:Header/><soapenv:Body><tem:Consulta><tem:expresionImpresa>{$expression}</tem:expresionImpresa></tem:Consulta></soapenv:Body>"
            .'</soapenv:Envelope>';
    }

    /** @return 'valid'|'cancelled'|'not_found'|'unavailable' */
    private function state(string $xml): string
    {
        $document = new DOMDocument;
        $internal = libxml_use_internal_errors(true);
        // LIBXML_NONET only: never LIBXML_NOENT nor LIBXML_DTDLOAD, which would expand entities or load a DTD.
        $loaded = $xml !== '' && stripos($xml, '<!DOCTYPE') === false && $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($internal);

        if (! $loaded || $document->doctype !== null) {
            return 'unavailable';
        }

        $path = new DOMXPath($document);
        $path->registerNamespace('a', self::ANSWER_NAMESPACE);

        foreach ($path->query('//a:Estado') ?: [] as $state) {
            return self::STATES[trim($state->nodeValue ?? '')] ?? 'unavailable';
        }

        return 'unavailable';
    }
}
