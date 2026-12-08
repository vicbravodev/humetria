<?php

declare(strict_types=1);

use App\Modules\WorkerAccess\Http\Controllers\Api\AppLinksController;

mutates(AppLinksController::class);

/*
 * The invitation's link opens the app when it is installed (iOS universal links, Android App Links): the site says which app
 * may open which addresses. Without the app's ids configured it says nothing, and the link opens the web as always.
 */
beforeEach(function (): void {
    config([
        'worker_access.app.ios_app_ids' => ['ABCDE12345.mx.humetria.app'],
        'worker_access.app.android_package' => 'mx.humetria.app',
        'worker_access.app.android_cert_sha256' => ['AA:BB:CC'],
    ]);
});

it('tells iOS that the app opens the invitation\'s links, and only them', function (): void {
    $this->get('/.well-known/apple-app-site-association')->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['applinks' => ['details' => [[
            'appIDs' => ['ABCDE12345.mx.humetria.app'],
            'components' => [['/' => '/access/*'], ['/' => '/me/*/link/*']],
        ]]]]);
});

it('tells Android which app, signed with which certificate, opens the site\'s links', function (): void {
    $this->get('/.well-known/assetlinks.json')->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => 'mx.humetria.app', 'sha256_cert_fingerprints' => ['AA:BB:CC']],
        ]]);
});

it('says nothing while the app\'s ids are not configured: the link opens the web', function (string $path, string $key): void {
    config(["worker_access.app.{$key}" => []]);

    $this->get($path)->assertNotFound();
})->with([
    'iOS' => ['/.well-known/apple-app-site-association', 'ios_app_ids'],
    'Android' => ['/.well-known/assetlinks.json', 'android_cert_sha256'],
]);

it('reads the ids from the environment, comma separated, none out of the box', function (): void {
    expect(config('worker_access.app.android_package'))->toBe('mx.humetria.app');

    $config = appLinksConfig(['WORKER_APP_IOS_APP_IDS' => 'AB.mx.humetria.app, CD.mx.humetria.app', 'WORKER_APP_ANDROID_CERT_SHA256' => 'AA:BB']);
    $empty = appLinksConfig(['WORKER_APP_IOS_APP_IDS' => '', 'WORKER_APP_ANDROID_CERT_SHA256' => '']);

    expect($config['app']['ios_app_ids'])->toBe(['AB.mx.humetria.app', 'CD.mx.humetria.app'])
        ->and($config['app']['android_cert_sha256'])->toBe(['AA:BB'])
        ->and($empty['app']['ios_app_ids'])->toBe([])
        ->and($empty['app']['android_cert_sha256'])->toBe([]);
});

/**
 * config/worker_access.php read fresh with `$env`. Dotenv loads .env into $_ENV and $_SERVER, which win over putenv(): the three
 * are set and put back as they were.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function appLinksConfig(array $env): array
{
    $before = [];

    foreach ($env as $key => $value) {
        $before[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    try {
        return require base_path('config/worker_access.php');
    } finally {
        foreach ($before as $key => [$process, $envValue, $serverValue]) {
            putenv($process === false ? $key : "{$key}={$process}");
            if ($envValue === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $envValue;
            }
            if ($serverValue === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $serverValue;
            }
        }
    }
}
