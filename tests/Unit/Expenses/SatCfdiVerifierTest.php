<?php

declare(strict_types=1);

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Support\SatCfdiVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

mutates(SatCfdiVerifier::class);

// The SAT's ConsultaCFDIService answers the state of a CFDI. Its three real answers are fixtures; anything else, or no
// answer at all, is `unavailable`, never an exception: the job tries again later.

beforeEach(function (): void {
    config(['expenses.sat_url' => 'https://sat.test/ConsultaCFDIService.svc', 'expenses.sat_timeout_seconds' => 10]);
});

function satAnswer(string $name): string
{
    return (string) file_get_contents(dirname(__DIR__, 2)."/Fixtures/expenses/sat-{$name}.xml");
}

function satFacts(string $issuer = 'AAA010101AAA', int $totalCents = 10_403_20): CfdiFacts
{
    return new CfdiFacts('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', $issuer, 'XAXX010101000', $totalCents, CarbonImmutable::parse('2026-11-20'), [['key' => '90111800', 'amount' => 1_000_000]]);
}

it('maps each state the SAT answers', function (string $answer, string $state): void {
    Http::fake(['sat.test/*' => Http::response(satAnswer($answer), 200, ['Content-Type' => 'text/xml; charset=utf-8'])]);

    expect((new SatCfdiVerifier)->verify(satFacts())->state)->toBe($state);
})->with([
    'Vigente' => ['vigente', 'valid'],
    'Cancelado' => ['cancelado', 'cancelled'],
    'No Encontrado' => ['no-encontrado', 'not_found'],
]);

it('asks the SAT through SOAP for the invoice, with its total to exactly two decimals', function (int $cents, string $total): void {
    Http::fake(['sat.test/*' => Http::response(satAnswer('vigente'))]);

    (new SatCfdiVerifier)->verify(satFacts(totalCents: $cents));

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://sat.test/ConsultaCFDIService.svc'
        && $request->method() === 'POST'
        && $request->header('SOAPAction') === ['http://tempuri.org/IConsultaCFDIService/Consulta']
        && str_starts_with($request->header('Content-Type')[0] ?? '', 'text/xml')
        && str_contains($request->body(), "<tem:expresionImpresa>?re=AAA010101AAA&amp;rr=XAXX010101000&amp;tt={$total}&amp;id=5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B</tem:expresionImpresa>"));
})->with([
    'the hotel' => [10_403_20, '10403.20'],
    'whole pesos' => [500_00, '500.00'],
    'cents only' => [7, '0.07'],
    'millions, without separators' => [1_234_567_89, '1234567.89'],
]);

it('escapes an RFC with an ampersand inside the envelope', function (): void {
    Http::fake(['sat.test/*' => Http::response(satAnswer('vigente'))]);

    (new SatCfdiVerifier)->verify(satFacts(issuer: 'A&B010101AAA'));

    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), '?re=A&amp;B010101AAA&amp;rr='));
});

it('waits for the SAT no longer than its timeout', function (): void {
    config(['expenses.sat_timeout_seconds' => 7]);
    $timeout = null;
    Http::fake(function (Request $request, array $options) use (&$timeout) {
        $timeout = $options['timeout'] ?? null;

        return Http::response(satAnswer('vigente'));
    });

    (new SatCfdiVerifier)->verify(satFacts());

    expect($timeout)->toBe(7);
});

it('says the SAT is unavailable when it does not answer, fails, or answers something else', function (Closure $answer): void {
    Http::fake(['sat.test/*' => $answer]);

    expect((new SatCfdiVerifier)->verify(satFacts())->state)->toBe('unavailable');
})->with([
    'a timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
    'a server error' => [fn () => fn () => Http::response(satAnswer('vigente'), 500)],
    'garbage' => [fn () => fn () => Http::response('<html>Servicio no disponible</html>')],
    'not XML at all' => [fn () => fn () => Http::response('')],
    'a state it does not know' => [fn () => fn () => Http::response(str_replace('>Vigente<', '>En proceso<', satAnswer('vigente')))],
    'a DOCTYPE' => [fn () => fn () => Http::response('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e "Vigente">]>'.str_replace('>Vigente<', '>&e;<', satAnswer('vigente')))],
]);
