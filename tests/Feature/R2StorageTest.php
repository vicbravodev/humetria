<?php

declare(strict_types=1);

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;

/*
 * The companies' files live in Cloudflare R2 (docs/operations/storage.md): a private bucket for what only the app serves and
 * a public one, behind its own domain, for logos and careers images. Nothing here reaches R2: the S3 client gets a handler
 * that records each request and answers 200.
 */

/** @return ArrayObject<int, RequestInterface> */
function recordR2Requests(): ArrayObject
{
    $requests = new ArrayObject;

    foreach (['r2', 'r2_public', 'r2_careers'] as $disk) {
        config([
            "filesystems.disks.{$disk}.key" => 'key',
            "filesystems.disks.{$disk}.secret" => 'secret',
            "filesystems.disks.{$disk}.endpoint" => 'https://account.r2.cloudflarestorage.com',
            "filesystems.disks.{$disk}.http_handler" => function (RequestInterface $request) use ($requests) {
                $requests[] = $request;

                return Create::promiseFor(new Response(200));
            },
        ]);
        Storage::forgetDisk($disk);
    }

    config(['filesystems.disks.r2.bucket' => 'humetria-files', 'filesystems.disks.r2_public.bucket' => 'humetria-public', 'filesystems.disks.r2_careers.bucket' => 'humetria-public']);

    return $requests;
}

it('talks to R2 as S3 with path-style addressing in the auto region', function (string $disk): void {
    recordR2Requests();

    expect(config("filesystems.disks.{$disk}"))->toMatchArray(['driver' => 's3', 'region' => 'auto', 'use_path_style_endpoint' => true])
        ->and(Storage::disk($disk))->toBeInstanceOf(AwsS3V3Adapter::class);
})->with(['r2', 'r2_public', 'r2_careers']);

it('writes a private file to its bucket at the account endpoint', function (): void {
    $requests = recordR2Requests();

    expect(Storage::disk('r2')->put('receipts/acme/ticket.pdf', 'pdf'))->toBeTrue();

    expect((string) $requests[0]->getUri())->toBe('https://account.r2.cloudflarestorage.com/humetria-files/receipts/acme/ticket.pdf')
        ->and($requests[0]->getMethod())->toBe('PUT');
});

it('sends no checksum R2 does not take on a whole object, only when an operation requires one', function (): void {
    $requests = recordR2Requests();

    Storage::disk('r2')->put('receipts/acme/ticket.pdf', 'pdf');

    $headers = array_map(strtolower(...), array_keys($requests[0]->getHeaders()));
    expect(array_filter($headers, fn (string $header): bool => str_starts_with($header, 'x-amz-checksum-') || $header === 'x-amz-sdk-checksum-algorithm'))->toBe([]);
});

it('gives the private disk no public address', function (): void {
    expect(config('filesystems.disks.r2'))->not->toHaveKey('url');
});

it('serves the public files from the public domain, careers images under their own root', function (): void {
    config(['filesystems.disks.r2_public.url' => 'https://archivos.example.com', 'filesystems.disks.r2_careers.url' => 'https://archivos.example.com']);
    recordR2Requests();

    expect(Storage::disk('r2_public')->url('logos/acme/logo.png'))->toBe('https://archivos.example.com/logos/acme/logo.png')
        ->and(Storage::disk('r2_careers')->url('cover/acme/a.webp'))->toBe('https://archivos.example.com/careers/cover/acme/a.webp');
});

it('keeps every company file in R2 in production, the private ones never in the public bucket', function (): void {
    $root = dirname(__DIR__, 2);
    preg_match_all("/'([a-z_]+)' => env\\('([A-Z_]+_DISK)'/", (string) file_get_contents($root.'/config/filesystems.php'), $disks, PREG_SET_ORDER);
    preg_match_all('/^([A-Z0-9_]+)=(.*)$/m', (string) file_get_contents($root.'/.env.production.example'), $lines, PREG_SET_ORDER);
    $production = array_column($lines, 2, 1);
    $public = ['tenant_logos' => 'r2_public', 'careers_images' => 'r2_careers'];

    expect($disks)->toHaveCount(10); // the default disk and the nine of the modules

    foreach ($disks as [, $key, $variable]) {
        expect($production[$variable] ?? null)->toBe($public[$key] ?? 'r2', "{$variable} in .env.production.example");
    }

    expect(array_intersect_key($production, array_flip(['R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'R2_ENDPOINT', 'R2_BUCKET', 'R2_PUBLIC_BUCKET', 'R2_PUBLIC_URL'])))->toHaveCount(6)
        ->and($production['R2_ACCESS_KEY_ID'].$production['R2_SECRET_ACCESS_KEY'])->toBe('');
});
