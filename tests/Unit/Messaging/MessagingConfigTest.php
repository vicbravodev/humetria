<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Tests\TestCase;

uses(TestCase::class);

/** The config files parse their environment strings into lists; read them fresh with the variables set. */
function configWith(string $file, array $env): array
{
    // Dotenv loads .env into $_ENV/$_SERVER, which win over putenv(); set all three and restore them.
    $before = [];

    foreach ($env as $key => $value) {
        $before[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];
        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    try {
        return require config_path($file);
    } finally {
        foreach ($before as $key => [$envValue, $serverValue]) {
            putenv($key);
            $envValue === null ? Arr::forget($_ENV, $key) : $_ENV[$key] = $envValue;
            $serverValue === null ? Arr::forget($_SERVER, $key) : $_SERVER[$key] = $serverValue;
        }
    }
}

it('reads the recipient keys as version => key', function (): void {
    $keys = configWith('messaging.php', ['MESSAGING_RECIPIENT_KEYS' => '1:YWJj,2:ZGVm'])['recipient_keys'];

    expect($keys)->toBe([1 => 'YWJj', 2 => 'ZGVm']);
});

it('has no recipient keys by default', function (): void {
    expect(configWith('messaging.php', [])['recipient_keys'])->toBe([]);
});

it('accepts the current and the previous app secret during a rotation, and never a null', function (): void {
    expect(configWith('whatsapp.php', ['WHATSAPP_APP_SECRET' => 'new', 'WHATSAPP_APP_SECRET_PREVIOUS' => 'old'])['app_secrets'])->toBe(['new', 'old'])
        ->and(configWith('whatsapp.php', ['WHATSAPP_APP_SECRET' => 'new'])['app_secrets'])->toBe(['new'])
        ->and(configWith('whatsapp.php', [])['app_secrets'])->toBe([]);
});

it('adds the templates of WHATSAPP_TEMPLATES_ENABLED to the approved ones, trimmed and without blanks', function (): void {
    $enabled = configWith('whatsapp.php', ['WHATSAPP_TEMPLATES_ENABLED' => ' new_one_v1 ,,other_v2'])['templates']['enabled'];

    expect($enabled)->toContain('leave_decision_v1', 'trauma_invite_v1')
        ->and(array_slice($enabled, -2))->toBe(['new_one_v1', 'other_v2'])
        ->and($enabled)->not->toContain('')
        ->and(configWith('whatsapp.php', [])['templates']['enabled'])->not->toContain('');
});

it('accepts the current and the previous Resend webhook secret, and never a null', function (): void {
    expect(configWith('services.php', ['RESEND_WEBHOOK_SECRET' => 'new', 'RESEND_WEBHOOK_SECRET_PREVIOUS' => 'old'])['resend']['webhook_secrets'])->toBe(['new', 'old'])
        ->and(configWith('services.php', [])['resend']['webhook_secrets'])->toBe([])
        ->and(config('services.resend.webhook_tolerance_seconds'))->toBe(300);
});

it('ships with the function off and unpaused', function (): void {
    expect(config('whatsapp.enabled'))->toBeFalse()
        ->and(config('whatsapp.paused'))->toBeFalse()
        ->and(config('whatsapp.language'))->toBe('es_MX');
});
