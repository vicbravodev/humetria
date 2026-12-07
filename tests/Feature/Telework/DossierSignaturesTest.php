<?php

declare(strict_types=1);

use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Enums\AckChannel;
use App\Modules\Telework\Models\Acknowledgement;
use App\Modules\Telework\Support\DossierSignatures;
use App\Modules\Tenancy\Models\Tenant;

mutates(DossierSignatures::class);

/*
 * How a center's confirmations and equipment answers were signed, as its dossier says it (spec «Firma por documento» §9):
 * counted by level, the strongest first, never who; the sentence of the folio and the QR only when there is an acta.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
});

/** A confirmation given by `$channel`, with the acta `$signatureId` or none. */
function givenAck(AckChannel $channel, ?string $signatureId = null): Acknowledgement
{
    return (new Acknowledgement)->forceFill(['channel' => $channel, 'signature_id' => $signatureId]);
}

function dossierSignatures(): DossierSignatures
{
    return resolve(DossierSignatures::class);
}

it('says nothing while nobody confirmed or answered anything', function (): void {
    expect(dossierSignatures()->of([], ['signed' => 0, 'unsigned' => 0]))->toBeNull();
});

it('counts what has no acta by its channel, without the sentence of the folio', function (): void {
    $given = [givenAck(AckChannel::Portal), givenAck(AckChannel::Manual), givenAck(AckChannel::Panel), givenAck(AckChannel::Manual)];

    expect(dossierSignatures()->of($given, ['signed' => 0, 'unsigned' => 2]))
        ->toBe('Acuses de documentos: Confirmación sin firma: 2 · En papel: 2. Respuestas sobre equipo: Confirmación sin firma: 2.');
});

it('counts each acta by its level, the key before the tablet, and says how an acta is verified', function (): void {
    $key = Signature::factory()->create(['tenant_id' => $this->tenant->id]);
    $tablet = Signature::factory()->badge()->create(['tenant_id' => $this->tenant->id]);
    $given = [givenAck(AckChannel::Portal, $tablet->id), givenAck(AckChannel::Manual), givenAck(AckChannel::Portal, $key->id), givenAck(AckChannel::Portal, $tablet->id)];

    expect(dossierSignatures()->of($given, ['signed' => 0, 'unsigned' => 0]))
        ->toBe('Acuses de documentos: Firmado con su llave: 1 · Firmado en la tableta: 2 · En papel: 1. Cada acta de firma se verifica con su folio y su código QR.');
});

it('says how an acta is verified when only an answer about equipment was signed', function (): void {
    expect(dossierSignatures()->of([], ['signed' => 1, 'unsigned' => 0]))
        ->toBe('Respuestas sobre equipo: Firmado con su llave: 1. Cada acta de firma se verifica con su folio y su código QR.');
});

it('counts as unsigned a confirmation whose acta is not found', function (): void {
    expect(dossierSignatures()->of([givenAck(AckChannel::Portal, '00000000-0000-4000-8000-000000000001')], ['signed' => 0, 'unsigned' => 0]))
        ->toBe('Acuses de documentos: Confirmación sin firma: 1.');
});
