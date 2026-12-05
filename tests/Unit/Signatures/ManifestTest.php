<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Support\Manifest;

mutates(Manifest::class);

/**
 * The hex manifest of a fixed acta, with one input changed: the tenant, the signer, the name, a field of the document, the
 * stroke or the nonce.
 *
 * @param  array<string, mixed>  $changes
 */
function signedManifest(array $changes = []): string
{
    $field = fn (string $key, mixed $default): mixed => array_key_exists($key, $changes) ? $changes[$key] : $default;
    $document = new SignableDocument(
        kind: $field('kind', 'disclosure.policy'),
        reference: $field('reference', 'doc-1'),
        title: $field('title', 'Política de prevención'),
        text: $field('text', "Recibí la política.\nLa leí."),
        fileSha256: $field('fileSha256', null),
        withStroke: true,
        onTablet: false,
        unsignedUrl: null,
        returnUrl: '/me/acme',
    );
    $stroke = $field('stroke', Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]]));

    return Manifest::hex($field('tenant', 'tenant-a'), $field('signer', Signer::person('employee-1')), $field('name', 'Ana López'), $document, $stroke, $field('nonce', 'signature-1'));
}

it('gives the same hash for the same inputs, 32 raw bytes', function (): void {
    $document = new SignableDocument('disclosure.policy', 'doc-1', 'Política', 'Texto', null, true, false, null, '/me/acme');
    $hash = Manifest::hash('tenant-a', Signer::account(7), 'Ana', $document, null, 'signature-1');

    expect($hash)->toBe(Manifest::hash('tenant-a', Signer::account(7), 'Ana', $document, null, 'signature-1'))
        ->and(strlen($hash))->toBe(32)
        ->and(bin2hex($hash))->toBe(Manifest::hex('tenant-a', Signer::account(7), 'Ana', $document, null, 'signature-1'))
        ->and(signedManifest())->toBe(signedManifest());
});

it('changes the hash when any field changes', function (array $changes): void {
    expect(signedManifest($changes))->not->toBe(signedManifest());
})->with([
    'tenant' => [fn (): array => ['tenant' => 'tenant-b']],
    'signer id' => [fn (): array => ['signer' => Signer::person('employee-2')]],
    'signer type' => [fn (): array => ['signer' => Signer::account(1)]],
    'name' => [fn (): array => ['name' => 'Ana López García']],
    'kind' => [fn (): array => ['kind' => 'telework.contract']],
    'reference' => [fn (): array => ['reference' => 'doc-2']],
    'title' => [fn (): array => ['title' => 'Política nueva']],
    'text' => [fn (): array => ['text' => "Recibí la política.\nNo la leí."]],
    'file hash' => [fn (): array => ['fileSha256' => str_repeat('a', 64)]],
    'stroke' => [fn (): array => ['stroke' => Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 11]]]])]],
    'no stroke' => [fn (): array => ['stroke' => null]],
    'nonce' => [fn (): array => ['nonce' => 'signature-2']],
]);

it('hashes a CRLF text as its LF form', function (): void {
    expect(signedManifest(['text' => "Recibí la política.\r\nLa leí."]))->toBe(signedManifest());
});

it('hashes exactly the canonical manifest, where the brand never enters', function (): void {
    $text = 'Recibí la política.';
    $canonical = '{"v":1,"tenant":"tenant-a","signer":{"type":"account","id":7,"name":"José Pérez"},"document":{"kind":"disclosure.policy","reference":"doc/1","title":"Política","text_sha256":"'.hash('sha256', $text).'","file_sha256":null},"stroke_sha256":null,"nonce":"signature-1"}';
    $document = new SignableDocument('disclosure.policy', 'doc/1', 'Política', $text, null, false, false, null, '/admin/acme');

    expect(Manifest::hex('tenant-a', Signer::account(7), 'José Pérez', $document, null, 'signature-1'))->toBe(hash('sha256', $canonical));
});

it('hashes a person, a file and a stroke into the manifest', function (): void {
    $stroke = Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]]);
    $document = new SignableDocument('telework.contract', 'c-1', 'Contrato', 'Texto', str_repeat('b', 64), true, false, null, '/me/acme');
    $canonical = '{"v":1,"tenant":"tenant-a","signer":{"type":"person","id":"employee-1","name":"Ana"},"document":{"kind":"telework.contract","reference":"c-1","title":"Contrato","text_sha256":"'.hash('sha256', 'Texto').'","file_sha256":"'.str_repeat('b', 64).'"},"stroke_sha256":"'.$stroke?->sha256().'","nonce":"signature-1"}';

    expect(Manifest::hex('tenant-a', Signer::person('employee-1'), 'Ana', $document, $stroke, 'signature-1'))->toBe(hash('sha256', $canonical));
});

it('tells the module of a document by the prefix of its kind', function (): void {
    $document = new SignableDocument('disclosure.policy', 'doc-1', 'Política', 'Texto', null, true, false, null, '/me/acme', ['choice' => 'receive']);

    expect($document->module())->toBe('disclosure')
        ->and($document->answer)->toBe(['choice' => 'receive']);
});

it('knows who signs: a person or an account', function (): void {
    expect(Signer::person('employee-1'))->employeeId->toBe('employee-1')->userId->toBeNull()
        ->and(Signer::account(7))->employeeId->toBeNull()->userId->toBe(7);
});
