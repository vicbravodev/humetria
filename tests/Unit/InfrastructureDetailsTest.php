<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * scripts/infra-details.php keeps the address of a server and the endpoint of an account out of Git: the repository is
 * public, and one that turned private would keep them in its history all the same. The job changes of tests.yml runs it
 * on the lines a pull request adds. The values of these tests are built from pieces, so this file passes its own check.
 */

/**
 * What the script answers for this text: its exit code and what it printed.
 *
 * @param  list<string>  $arguments
 * @return array{code: int, output: string}
 */
function infrastructureDetailsIn(string $text, array $arguments = []): array
{
    $process = new Process(['php', dirname(__DIR__, 2).'/scripts/infra-details.php', ...$arguments]);
    $process->setInput($text);
    $process->run();

    return ['code' => (int) $process->getExitCode(), 'output' => $process->getOutput()];
}

/** An address of the public internet that belongs to no one this project trusts. */
function publicServerAddress(): string
{
    return implode('.', ['45', '33', '12', '7']);
}

it('rejects the address of a server', function (string $line): void {
    $result = infrastructureDetailsIn($line);

    expect($result['code'])->toBe(1)
        ->and($result['output'])->toContain(publicServerAddress());
})->with([
    'in a sentence' => ['Los registros A apuntan a '.publicServerAddress().'; el resto va por Cloudflare.'],
    'in an address' => ['ssh deploy@'.publicServerAddress()],
    'in a URL with its port' => ['http://'.publicServerAddress().':3000/'],
    'at the end of a sentence' => ['El VPS es '.publicServerAddress().'.'],
]);

it('rejects the endpoint of an account in R2', function (string $host): void {
    $result = infrastructureDetailsIn("AWS_ENDPOINT=https://{$host}");

    expect($result['code'])->toBe(1)
        ->and($result['output'])->toContain($host);
})->with([
    'the S3 endpoint' => [str_repeat('9f3c', 8).'.r2.cloudflarestorage.com'],
    'the public one of a bucket' => ['pub-'.str_repeat('c0de', 8).'.r2.dev'],
]);

it('lets through what is not a server of the project', function (string $line): void {
    expect(infrastructureDetailsIn($line)['code'])->toBe(0);
})->with([
    'a private network' => ['DB_HOST=10.0.1.5, REDIS_HOST=192.168.1.20, APP_URL=http://127.0.0.1:8000'],
    'an address of the documentation ranges' => ['La persona entra desde 203.0.113.7'],
    'an edge of Cloudflare' => ['CF-Connecting-IP llega desde 104.16.0.9'],
    'the version of a browser' => ['Mozilla/5.0 Chrome/124.0.0.0 Safari/537.36 OPR/114.0.0.0'],
    'a numeral of a norm' => ['Ver el numeral 5.3.3.2.2 de la norma.'],
    'an address on the list of known ones' => ['example.com responde desde 93.184.215.14'],
    'the endpoint with the account left out' => ['AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com'],
    'nothing at all' => [''],
]);

it('reads only the lines a change adds', function (): void {
    $diff = implode("\n", [
        'diff --git a/docs/operations/staging.md b/docs/operations/staging.md',
        '--- a/docs/operations/staging.md',
        '+++ b/docs/operations/staging.md',
        '@@ -65 +65 @@',
        '- Cloudflare: registros A `staging` → '.publicServerAddress(),
        '+ Cloudflare: registros A `staging` → la IP del VPS que muestra Dokploy',
    ]);

    expect(infrastructureDetailsIn($diff, ['--diff'])['code'])->toBe(0);

    $result = infrastructureDetailsIn(str_replace('la IP del VPS que muestra Dokploy', publicServerAddress(), $diff), ['--diff']);

    expect($result['code'])->toBe(1)
        ->and($result['output'])->toContain('docs/operations/staging.md')
        ->toContain(publicServerAddress());
});

it('finds none in the files of the repository', function (): void {
    $root = dirname(__DIR__, 2);
    $listed = new Process(['git', 'ls-files', '-z'], $root);
    $listed->mustRun();

    // The lock files pin versions and hashes of packages, not servers.
    $files = array_values(array_filter(
        explode("\0", $listed->getOutput()),
        fn (string $file): bool => $file !== '' && ! in_array(basename($file), ['composer.lock', 'package-lock.json'], true),
    ));

    // The listing works: an empty one would pass in silence.
    expect($files)->toContain('docs/operations/staging.md');

    $checked = new Process(['php', "{$root}/scripts/infra-details.php", ...$files], $root);
    $checked->run();

    // Put a pointer in place of the value (the IP that Dokploy shows, the endpoint in Cloudflare → R2). A value that is
    // no server, such as a fake address of a test, goes on the list of known ones in the script, with its reason.
    expect($checked->getOutput())->toBe('')
        ->and($checked->getExitCode())->toBe(0);
});
