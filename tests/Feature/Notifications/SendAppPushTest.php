<?php

declare(strict_types=1);

use App\Modules\Notifications\Actions\SendAppPush;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Exceptions\PushRateLimited;
use App\Modules\Notifications\Exceptions\PushUnavailable;
use App\Modules\Notifications\Jobs\DeliverAppPush;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Notifications\Support\ApnsConfig;
use App\Modules\Notifications\Support\FcmConfig;
use App\Modules\Notifications\Support\Jwt;
use App\Modules\Notifications\Support\PushAnswer;
use App\Modules\Notifications\Support\PushCredentials;
use App\Modules\Notifications\Support\PushHttp;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

mutates(SendAppPush::class, DeliverAppPush::class, PushKind::class, PushHttp::class, PushAnswer::class, ApnsConfig::class, FcmConfig::class, PushCredentials::class, Jwt::class);

/*
 * The notice to the installed app: one POST to Apple (APNs) or Google (FCM), with the kind's fixed title and text and nothing of the
 * person. The HTTP client of Laravel is faked, never the network.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $apple = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($apple, $applePem);
    $this->applePublic = openssl_pkey_get_details($apple)['key'];
    $google = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($google, $googlePem);
    $this->googlePublic = openssl_pkey_get_details($google)['key'];
    config(['services.apns' => ['key_id' => 'ABC123DEFG', 'team_id' => '2U3D87N9YL', 'private_key' => str_replace("\n", '\n', $applePem), 'bundle_id' => 'mx.humetria.app', 'environment' => 'production']]);
    config(['services.fcm.credentials' => json_encode(['project_id' => 'humetria-push', 'client_email' => 'push@humetria-push.iam.gserviceaccount.com', 'private_key' => $googlePem, 'token_uri' => 'https://oauth2.googleapis.com/token'])]);
    $this->iphone = AppPushToken::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->android = AppPushToken::factory()->android()->create(['tenant_id' => $this->tenant->id]);
});

/** @return array<string, mixed> */
function jwtPart(string $jwt, int $part): array
{
    $decoded = json_decode((string) base64_decode(strtr(explode('.', $jwt)[$part], '-_', '+/'), true), true);

    return is_array($decoded) ? $decoded : [];
}

/** Whether `$jwt` is an ES256 signature (r and s, 32 bytes each) that `$publicPem` checks. */
function es256Checks(string $jwt, string $publicPem): bool
{
    [$header, $claims, $signature] = explode('.', $jwt);
    $raw = (string) base64_decode(strtr($signature, '-_', '+/'), true);
    $integer = static function (string $bytes): string {
        $bytes = ltrim($bytes, "\0");
        $bytes = (ord($bytes[0]) & 0x80) !== 0 ? "\0".$bytes : $bytes;

        return "\x02".chr(strlen($bytes)).$bytes;
    };
    $sequence = $integer(substr($raw, 0, 32)).$integer(substr($raw, 32));

    return strlen($raw) === 64 && openssl_verify("{$header}.{$claims}", "\x30".chr(strlen($sequence)).$sequence, $publicPem, OPENSSL_ALGO_SHA256) === 1;
}

function googleFake(mixed $send, int $expiresIn = 3599): void
{
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.access', 'expires_in' => $expiresIn, 'token_type' => 'Bearer']),
        'fcm.googleapis.com/*' => $send,
    ]);
}

describe('to an iPhone (APNs)', function (): void {
    it('posts once to Apple with a provider token signed with the key, the app as topic and only the kind\'s fixed text', function (): void {
        Http::fake(['*' => Http::response('', 200)]);
        Log::spy();

        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $jwt = substr($request->header('authorization')[0], strlen('bearer '));

            return $request->method() === 'POST'
                && $request->url() === 'https://api.push.apple.com/3/device/'.$this->iphone->token
                && str_starts_with($request->header('authorization')[0], 'bearer ')
                && jwtPart($jwt, 0) === ['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'ABC123DEFG']
                && jwtPart($jwt, 1) === ['iss' => '2U3D87N9YL', 'iat' => 1796839200]
                && es256Checks($jwt, $this->applePublic)
                && $request->header('apns-topic') === ['mx.humetria.app']
                && $request->header('apns-push-type') === ['alert']
                && $request->header('apns-priority') === ['10']
                && $request->header('apns-expiration') === ['1796842800']
                && $request->header('apns-collapse-id') === ['mark_reviewed']
                && $request->data() === ['aps' => ['alert' => ['title' => 'Registro de jornada', 'body' => 'Recursos Humanos revisó una de sus marcas'], 'sound' => 'default'], 'kind' => 'mark_reviewed'];
        });
        expect($this->iphone->fresh()?->last_success_at?->equalTo(now()))->toBeTrue();
        Log::shouldHaveReceived('info')->with('push.sent', ['token_id' => $this->iphone->id])->once();
    });

    it('goes to Apple\'s sandbox for an app built from Xcode', function (): void {
        config(['services.apns.environment' => 'sandbox']);
        Http::fake(['*' => Http::response('', 200)]);

        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::SurveyPending);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.sandbox.push.apple.com/3/device/'.$this->iphone->token
            && $request['aps']['alert'] === ['title' => 'Encuestas', 'body' => 'Tiene una encuesta pendiente']);
    });

    it('signs the provider token once for 50 minutes, then a new one', function (): void {
        Http::fake(['*' => Http::response('', 200)]);

        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);
        $this->travel(49)->minutes();
        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);
        $this->travel(2)->minutes();
        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);

        $tokens = collect(Http::recorded())->map(fn (array $pair): string => $pair[0]->header('authorization')[0])->all();
        expect($tokens[0])->toBe($tokens[1])->and($tokens[2])->not->toBe($tokens[1]);
    });

    it('forgets a token Apple says is gone', function (int $status, string $reason): void {
        Http::fake(['*' => Http::response(['reason' => $reason], $status)]);
        Log::spy();

        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);

        expect(AppPushToken::query()->whereKey($this->iphone->id)->exists())->toBeFalse();
        Log::shouldHaveReceived('info')->with('push.expired', ['token_id' => $this->iphone->id, 'status' => $status])->once();
    })->with([[410, 'Unregistered'], [400, 'BadDeviceToken'], [400, 'DeviceTokenNotForTopic']]);

    it('keeps the token and logs any other refusal, with Apple\'s reason', function (int $status, string $reason): void {
        Http::fake(['*' => Http::response(['reason' => $reason], $status)]);
        Log::spy();

        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);

        expect(AppPushToken::query()->whereKey($this->iphone->id)->exists())->toBeTrue();
        Log::shouldHaveReceived('warning')->with('push.failed', ['token_id' => $this->iphone->id, 'status' => $status, 'reason' => $reason])->once();
    })->with([[400, 'BadTopic'], [403, 'InvalidProviderToken'], [413, 'PayloadTooLarge']]);

    it('signs a new provider token and tries again when Apple says it expired', function (): void {
        Http::fake(['*' => Http::response(['reason' => 'ExpiredProviderToken'], 403)]);
        $credentials = resolve(PushCredentials::class);
        $first = $credentials->apns(ApnsConfig::fromConfig() ?? throw new LogicException);

        expect(fn () => resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed))->toThrow(PushUnavailable::class);

        $this->travel(1)->seconds();
        expect($credentials->apns(ApnsConfig::fromConfig() ?? throw new LogicException))->not->toBe($first)
            ->and(AppPushToken::query()->whereKey($this->iphone->id)->exists())->toBeTrue();
    });

    it('waits a minute when Apple says too many, and retries when it fails or does not answer', function (): void {
        Http::fake(['*' => Http::sequence()->push(['reason' => 'TooManyRequests'], 429)->push('', 503)->pushFailedConnection()]);
        $send = fn () => resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);

        try {
            $send();
            $this->fail('No wait.');
        } catch (PushRateLimited $limited) {
            expect($limited->retryAfter)->toBe(60);
        }
        expect($send)->toThrow(PushUnavailable::class)
            ->and($send)->toThrow(PushUnavailable::class);
    });

    it('sends nothing, saying so, when the key is missing or is not a P-256 key', function (?string $key, string $log, string $reason): void {
        config(['services.apns.private_key' => $key]);
        Http::fake();
        Log::spy();

        resolve(SendAppPush::class)->handle($this->iphone->id, PushKind::MarkReviewed);

        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->with($log, Mockery::on(fn (array $context): bool => $context['reason'] === $reason))->once();
    })->with([
        'missing' => [null, 'push.unconfigured', 'apns_missing'],
        'empty' => ['', 'push.unconfigured', 'apns_missing'],
        'not a key' => ['-----BEGIN PRIVATE KEY-----', 'push.failed', 'invalid_keys'],
    ]);
});

describe('to an Android (FCM)', function (): void {
    it('trades a signed assertion for an access token and posts the kind\'s fixed text and the kind to the token', function (): void {
        googleFake(Http::response(['name' => 'projects/humetria-push/messages/1'], 200));
        Log::spy();

        resolve(SendAppPush::class)->handle($this->android->id, PushKind::CorrectionResolved);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }
            [$header, $claims, $signature] = explode('.', (string) $request['assertion']);

            return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && jwtPart($request['assertion'], 0) === ['alg' => 'RS256', 'typ' => 'JWT']
                && jwtPart($request['assertion'], 1) === ['iss' => 'push@humetria-push.iam.gserviceaccount.com', 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => 1796839200, 'exp' => 1796842800]
                && openssl_verify("{$header}.{$claims}", (string) base64_decode(strtr($signature, '-_', '+/'), true), $this->googlePublic, OPENSSL_ALGO_SHA256) === 1;
        });
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/humetria-push/messages:send'
            && $request->header('Authorization') === ['Bearer ya29.access']
            && $request->data() === ['message' => [
                'token' => $this->android->token,
                'notification' => ['title' => 'Registro de jornada', 'body' => 'Respondieron su solicitud de corrección'],
                'data' => ['kind' => 'correction_resolved'],
                'android' => ['priority' => 'HIGH', 'ttl' => '3600s', 'collapse_key' => 'correction_resolved', 'notification' => ['channel_id' => 'notices', 'tag' => 'correction_resolved']],
            ]]);
        expect($this->android->fresh()?->last_success_at?->equalTo(now()))->toBeTrue();
        Log::shouldHaveReceived('info')->with('push.sent', ['token_id' => $this->android->id])->once();
    });

    it('keeps the access token until five minutes before it ends', function (): void {
        googleFake(Http::response([], 200));

        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);
        $this->travel(54)->minutes();
        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);
        $this->travel(2)->minutes();
        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);

        Http::assertSentCount(5);
    });

    it('asks again for an access token Google refused, and tries again', function (): void {
        googleFake(Http::sequence()->push([], 401)->push([], 200));

        expect(fn () => resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed))->toThrow(PushUnavailable::class);
        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);

        Http::assertSentCount(4);
    });

    it('tries again when Google does not give the access token', function (mixed $answer): void {
        Http::fake(['oauth2.googleapis.com/*' => $answer, 'fcm.googleapis.com/*' => Http::response([], 200)]);

        expect(fn () => resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed))->toThrow(PushUnavailable::class);
        expect(Cache::get('push.fcm.'.hash('sha256', 'push@humetria-push.iam.gserviceaccount.com')))->toBeNull();
    })->with([
        'an error' => fn () => Http::response(['error' => 'invalid_grant'], 400),
        'no token' => fn () => Http::response(['expires_in' => 3599], 200),
        'no answer' => fn () => Http::failedConnection(),
    ]);

    it('forgets a token Google says is gone', function (int $status, array $error): void {
        googleFake(Http::response(['error' => $error], $status));

        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);

        expect(AppPushToken::query()->whereKey($this->android->id)->exists())->toBeFalse();
    })->with([
        'unregistered' => [404, ['status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']],
        'not a token' => [400, ['status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']],
        'of another project' => [403, ['status' => 'PERMISSION_DENIED', 'message' => 'SenderId mismatch']],
    ]);

    it('keeps the token and logs any other refusal', function (int $status, array $error): void {
        googleFake(Http::response(['error' => $error], $status));
        Log::spy();

        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);

        expect(AppPushToken::query()->whereKey($this->android->id)->exists())->toBeTrue();
        Log::shouldHaveReceived('warning')->with('push.failed', ['token_id' => $this->android->id, 'status' => $status, 'reason' => $error['status']])->once();
    })->with([
        'a bad message' => [400, ['status' => 'INVALID_ARGUMENT', 'message' => 'Invalid value at message.android.ttl']],
        'no permission' => [403, ['status' => 'PERMISSION_DENIED', 'message' => 'Permission denied']],
    ]);

    it('waits what Google asks, and retries when it fails or does not answer', function (): void {
        googleFake(Http::sequence()->push([], 429, ['Retry-After' => '120'])->push([], 500)->pushFailedConnection());
        $send = fn () => resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);

        try {
            $send();
            $this->fail('No wait.');
        } catch (PushRateLimited $limited) {
            expect($limited->retryAfter)->toBe(120);
        }
        expect($send)->toThrow(PushUnavailable::class)
            ->and($send)->toThrow(PushUnavailable::class);
    });

    it('sends nothing, saying so, when the account is missing, unreadable or its key is not an RSA key', function (mixed $credentials, string $log, string $reason): void {
        config(['services.fcm.credentials' => is_array($credentials) ? json_encode($credentials) : $credentials]);
        Http::fake();
        Log::spy();

        resolve(SendAppPush::class)->handle($this->android->id, PushKind::MarkReviewed);

        Http::assertNothingSent();
        Log::shouldHaveReceived('warning')->with($log, Mockery::on(fn (array $context): bool => $context['reason'] === $reason))->once();
    })->with([
        'missing' => [null, 'push.unconfigured', 'fcm_missing'],
        'not JSON' => ['{', 'push.unconfigured', 'fcm_invalid'],
        'no project' => [['client_email' => 'a@b', 'private_key' => 'k'], 'push.unconfigured', 'fcm_invalid'],
        'no account' => [['project_id' => 'p', 'private_key' => 'k'], 'push.unconfigured', 'fcm_invalid'],
        'no key' => [['project_id' => 'p', 'client_email' => 'a@b'], 'push.unconfigured', 'fcm_invalid'],
        'a token address that is not https' => [['project_id' => 'p', 'client_email' => 'a@b', 'private_key' => 'k', 'token_uri' => 'http://x'], 'push.unconfigured', 'fcm_invalid'],
        'a key that is not RSA' => [['project_id' => 'p', 'client_email' => 'a@b', 'private_key' => 'not a key'], 'push.failed', 'invalid_keys'],
    ]);
});

describe('the job', function (): void {
    it('waits what the service asked and sends nothing for a gone token or a blocked company', function (): void {
        Http::fake(['*' => Http::response(['reason' => 'TooManyRequests'], 429)]);
        $job = new DeliverAppPush($this->tenant->id, $this->iphone->id, PushKind::MarkReviewed);
        $job->withFakeQueueInteractions();

        $job->handle(resolve(Companies::class), resolve(SendAppPush::class));

        $job->assertReleased(60);

        $gone = new DeliverAppPush($this->tenant->id, '00000000-0000-4000-8000-000000000000', PushKind::MarkReviewed);
        $gone->withFakeQueueInteractions();
        $gone->handle(resolve(Companies::class), resolve(SendAppPush::class));
        $gone->assertNotReleased();
    });

    it('sends nothing for a company that is blocked', function (): void {
        Http::fake();
        $this->tenant->update(suspension());
        $job = new DeliverAppPush($this->tenant->id, $this->iphone->id, PushKind::MarkReviewed);
        $job->withFakeQueueInteractions();

        $job->handle(resolve(Companies::class), resolve(SendAppPush::class));

        Http::assertNothingSent();
    });

    it('logs the token\'s id when it gives up', function (): void {
        Log::spy();

        (new DeliverAppPush($this->tenant->id, $this->iphone->id, PushKind::MarkReviewed))->failed(new RuntimeException('x'));

        Log::shouldHaveReceived('warning')->with('push.failed', ['token_id' => $this->iphone->id, 'reason' => 'exhausted'])->once();
    });

    it('keeps the job three tries, waiting one and five minutes', function (): void {
        $job = new DeliverAppPush($this->tenant->id, $this->iphone->id, PushKind::MarkReviewed);

        expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);
    });
});

it('shows on the installed app the same fixed title and text as on the web app, for every kind', function (PushKind $kind): void {
    $worker = (string) file_get_contents(base_path('resources/js/lib/pwa/sw-rules.ts'));

    expect($worker)->toContain("title: '{$kind->title()}'")->toContain("'{$kind->body()}'");
})->with(PushKind::cases());
