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

    return Manifest::hex($field('tenant', '11111111-1111-4111-8111-111111111111'), $field('signer', Signer::person('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')), $field('name', 'Ana López'), $document, $stroke, $field('nonce', 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'));
}

it('gives the same hash for the same inputs, 32 raw bytes', function (): void {
    $document = new SignableDocument('disclosure.policy', 'doc-1', 'Política', 'Texto', null, true, false, null, '/me/acme');
    $hash = Manifest::hash('11111111-1111-4111-8111-111111111111', Signer::account(7), 'Ana', $document, null, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc');

    expect($hash)->toBe(Manifest::hash('11111111-1111-4111-8111-111111111111', Signer::account(7), 'Ana', $document, null, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'))
        ->and(strlen($hash))->toBe(32)
        ->and(bin2hex($hash))->toBe(Manifest::hex('11111111-1111-4111-8111-111111111111', Signer::account(7), 'Ana', $document, null, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'))
        ->and(signedManifest())->toBe(signedManifest());
});

it('changes the hash when any field changes', function (array $changes): void {
    expect(signedManifest($changes))->not->toBe(signedManifest());
})->with([
    'tenant' => [fn (): array => ['tenant' => '22222222-2222-4222-8222-222222222222']],
    'signer id' => [fn (): array => ['signer' => Signer::person('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb')]],
    'signer type' => [fn (): array => ['signer' => Signer::account(1)]],
    'name' => [fn (): array => ['name' => 'Ana López García']],
    'kind' => [fn (): array => ['kind' => 'telework.contract']],
    'reference' => [fn (): array => ['reference' => 'doc-2']],
    'title' => [fn (): array => ['title' => 'Política nueva']],
    'text' => [fn (): array => ['text' => "Recibí la política.\nNo la leí."]],
    'file hash' => [fn (): array => ['fileSha256' => str_repeat('a', 64)]],
    'stroke' => [fn (): array => ['stroke' => Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 11]]]])]],
    'no stroke' => [fn (): array => ['stroke' => null]],
    'nonce' => [fn (): array => ['nonce' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd']],
]);

it('hashes a CRLF text as its LF form', function (): void {
    expect(signedManifest(['text' => "Recibí la política.\r\nLa leí."]))->toBe(signedManifest());
});

it('hashes exactly the canonical manifest, where the brand never enters', function (): void {
    $text = 'Recibí la política.';
    $canonical = '{"v":1,"tenant":"11111111-1111-4111-8111-111111111111","signer":{"type":"account","id":7,"name":"José Pérez"},"document":{"kind":"disclosure.policy","reference":"doc/1","title":"Política","text_sha256":"'.hash('sha256', $text).'","file_sha256":null},"stroke_sha256":null,"nonce":"cccccccc-cccc-4ccc-8ccc-cccccccccccc"}';
    $document = new SignableDocument('disclosure.policy', 'doc/1', 'Política', $text, null, false, false, null, '/admin/acme');

    expect(Manifest::hex('11111111-1111-4111-8111-111111111111', Signer::account(7), 'José Pérez', $document, null, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'))->toBe(hash('sha256', $canonical));
});

it('hashes a person, a file and a stroke into the manifest', function (): void {
    $stroke = Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]]);
    $document = new SignableDocument('telework.contract', 'c-1', 'Contrato', 'Texto', str_repeat('b', 64), true, false, null, '/me/acme');
    $canonical = '{"v":1,"tenant":"11111111-1111-4111-8111-111111111111","signer":{"type":"person","id":"aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa","name":"Ana"},"document":{"kind":"telework.contract","reference":"c-1","title":"Contrato","text_sha256":"'.hash('sha256', 'Texto').'","file_sha256":"'.str_repeat('b', 64).'"},"stroke_sha256":"'.$stroke?->sha256().'","nonce":"cccccccc-cccc-4ccc-8ccc-cccccccccccc"}';

    expect(Manifest::hex('11111111-1111-4111-8111-111111111111', Signer::person('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'), 'Ana', $document, $stroke, 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'))->toBe(hash('sha256', $canonical));
});

it('tells the module of a document by the prefix of its kind', function (): void {
    $document = new SignableDocument('disclosure.policy', 'doc-1', 'Política', 'Texto', null, true, false, null, '/me/acme', ['choice' => 'receive']);

    expect($document->module())->toBe('disclosure')
        ->and($document->answer)->toBe(['choice' => 'receive']);
});

it('knows who signs: a person or an account', function (): void {
    expect(Signer::person('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'))->employeeId->toBe('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')->userId->toBeNull()
        ->and(Signer::account(7))->employeeId->toBeNull()->userId->toBe(7);
});

it('takes only a canonical lowercase UUID for a person', function (string $id): void {
    expect(fn () => Signer::person($id))->toThrow(InvalidArgumentException::class);
})->with([
    'not a uuid' => ['employee-1'],
    'uppercase' => ['AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA'],
    'braces' => ['{aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa}'],
    'no dashes' => ['aaaaaaaaaaaa4aaa8aaaaaaaaaaaaaaa'],
    'a trailing newline' => ["aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa\n"],
    'empty' => [''],
]);

it('takes only a canonical lowercase UUID for the company and the acta', function (string $tenant, string $nonce): void {
    $document = new SignableDocument('disclosure.policy', 'doc-1', 'Política', 'Texto', null, true, false, null, '/me/acme');

    expect(fn () => Manifest::hash($tenant, Signer::account(7), 'Ana', $document, null, $nonce))->toThrow(InvalidArgumentException::class);
})->with([
    'a company that is not a uuid' => ['tenant-a', 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'],
    'an uppercase company' => ['11111111-1111-4111-8111-11111111111A', 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'],
    'an acta that is not a uuid' => ['11111111-1111-4111-8111-111111111111', 'signature-1'],
    'an uppercase acta' => ['11111111-1111-4111-8111-111111111111', 'CCCCCCCC-CCCC-4CCC-8CCC-CCCCCCCCCCCC'],
]);

it('gives the hash of the text as the manifest takes it, CRLF read as LF', function (): void {
    expect(Manifest::textSha256("a\r\nb"))->toBe(hash('sha256', "a\nb"));
});
