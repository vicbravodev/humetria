<?php

declare(strict_types=1);

use App\Modules\Notifications\Actions\ForgetAppPushTokens;
use App\Modules\Notifications\Actions\StoreAppPushToken;
use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Http\Controllers\AppPushController;
use App\Modules\Notifications\Http\Requests\StoreAppPushTokenRequest;
use App\Modules\Notifications\Listeners\ForgetOnAccessRevoked;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\RevokeCredential;
use App\Modules\WorkerAccess\Events\WorkerAccessRevoked;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppPushController::class, StoreAppPushTokenRequest::class, StoreAppPushToken::class, ForgetAppPushTokens::class, ForgetOnAccessRevoked::class);

/*
 * The installed app allows the notices (contract docs/api/avisos.md): it hands the token its phone's push service gave it, and the
 * person and the phone come from the app's session, never from the body.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
    $this->iphone = bin2hex(random_bytes(32));
});

/** @param  array<string, mixed>  $body */
function appPush(string $method, array $body = [], ?string $token = null, string $slug = 'acme'): TestResponse
{
    return test()->json($method, "/api/worker/v1/companies/{$slug}/push", $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.($token ?? test()->token)]);
}

describe('allowing the notices', function (): void {
    it('keeps the token of the phone for the person and the key of the session, saying only its id and platform', function (): void {
        Log::spy();

        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone, 'employeeId' => 'not-hers'])->assertNoContent();

        $saved = AppPushToken::query()->sole();
        expect($saved->employee_id)->toBe($this->ana->id)
            ->and($saved->credential_id)->toBe($this->key->id)
            ->and($saved->tenant_id)->toBe($this->tenant->id)
            ->and($saved->platform)->toBe(AppPlatform::Ios)
            ->and($saved->token)->toBe($this->iphone)
            ->and($saved->toArray())->not->toHaveKey('token');
        Log::shouldHaveReceived('info')->with('push.app_registered', ['token_id' => $saved->id, 'platform' => 'ios', 'replaced' => false])->once();
    });

    it('takes an Android token from FCM', function (): void {
        $fcm = 'dQw4w9WgXcQ:APA91bH'.str_repeat('a_b-C', 28);

        appPush('PUT', ['platform' => 'android', 'token' => $fcm])->assertNoContent();

        expect(AppPushToken::query()->sole())->platform->toBe(AppPlatform::Android)->token->toBe($fcm);
    });

    it('keeps one token per phone: a new one replaces the one it had', function (): void {
        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone])->assertNoContent();
        $renewed = bin2hex(random_bytes(32));

        appPush('PUT', ['platform' => 'ios', 'token' => $renewed])->assertNoContent();

        expect(AppPushToken::query()->pluck('token')->all())->toBe([$renewed]);
    });

    it('passes a shared phone to whoever registered it last, leaving the other phones of the first person alone', function (): void {
        $beto = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
        $betoKey = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
        $other = AppPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id]);
        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone], AppSessions::open($betoKey)['token'])->assertNoContent();
        Log::spy();

        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone])->assertNoContent();

        expect(AppPushToken::query()->where('token', $this->iphone)->sole()->employee_id)->toBe($this->ana->id)
            ->and(AppPushToken::query()->whereKey($other->id)->exists())->toBeTrue();
        Log::shouldHaveReceived('info')->with('push.app_registered', Mockery::on(fn (array $context): bool => $context['replaced'] === true))->once();
    });

    it('refuses what is not a token of the platform it names', function (array $body, string $field): void {
        appPush('PUT', $body)->assertUnprocessable()->assertJsonValidationErrors($field);

        expect(AppPushToken::query()->count())->toBe(0);
    })->with([
        'no platform' => [['token' => str_repeat('a', 64)], 'platform'],
        'an unknown platform' => [['platform' => 'web', 'token' => str_repeat('a', 64)], 'platform'],
        'no token' => [['platform' => 'ios'], 'token'],
        'too short' => [['platform' => 'ios', 'token' => str_repeat('a', 31)], 'token'],
        'too long' => [['platform' => 'android', 'token' => str_repeat('a', 4097)], 'token'],
        'an iPhone token that is not hexadecimal' => [['platform' => 'ios', 'token' => str_repeat('g', 64)], 'token'],
        'an iPhone token in capitals' => [['platform' => 'ios', 'token' => str_repeat('A', 64)], 'token'],
        'an Android token with spaces' => [['platform' => 'android', 'token' => str_repeat('a ', 40)], 'token'],
        'an Android token with a slash' => [['platform' => 'android', 'token' => str_repeat('a/', 40)], 'token'],
    ]);

    it('takes the shortest and the longest token', function (int $length, string $platform): void {
        appPush('PUT', ['platform' => $platform, 'token' => str_repeat('a', $length)])->assertNoContent();
    })->with([[32, 'ios'], [4096, 'android']]);

    it('answers 401 without a session of the app and 404 for another company', function (): void {
        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone], 'not-a-session')->assertUnauthorized();
        Tenant::factory()->create(['slug' => 'otra']);
        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone], slug: 'otra')->assertNotFound();

        expect(AppPushToken::query()->withoutGlobalScopes()->count())->toBe(0);
    });
});

describe('giving the notices up', function (): void {
    it('forgets the token of this phone and none other, saying how many', function (): void {
        appPush('PUT', ['platform' => 'ios', 'token' => $this->iphone])->assertNoContent();
        $otherPhone = AppPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        Log::spy();

        appPush('DELETE')->assertNoContent();

        expect(AppPushToken::query()->pluck('id')->all())->toBe([$otherPhone->id]);
        Log::shouldHaveReceived('info')->with('push.app_tokens_forgotten', ['count' => 1, 'reason' => 'unsubscribed'])->once();
    });

    it('answers 204 and logs nothing when the phone had no token', function (): void {
        Log::spy();

        appPush('DELETE')->assertNoContent();

        Log::shouldNotHaveReceived('info', ['push.app_tokens_forgotten', Mockery::any()]);
    });
});

describe('when the access is taken away', function (): void {
    beforeEach(function (): void {
        $this->first = AppPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'credential_id' => $this->key->id]);
        $this->second = AppPushToken::factory()->android()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->betos = AppPushToken::factory()->create(['tenant_id' => $this->tenant->id]);
    });

    it('forgets every phone of the person when the whole access fell', function (string $reason): void {
        event(new WorkerAccessRevoked($this->ana->id, $reason));

        expect(AppPushToken::query()->pluck('id')->all())->toBe([$this->betos->id]);
    })->with(['reissued', 'left_company']);

    it('forgets only the phone of the key that fell', function (): void {
        Log::spy();

        event(new WorkerAccessRevoked($this->ana->id, 'not_me', $this->key->id));

        expect(AppPushToken::query()->pluck('id')->all())->toEqualCanonicalizing([$this->second->id, $this->betos->id]);
        Log::shouldHaveReceived('info')->with('push.app_tokens_forgotten', ['count' => 1, 'reason' => 'revoked'])->once();
    });

    it('forgets the phone when RH revokes its key, through the real action', function (): void {
        resolve(RevokeCredential::class)->handle($this->key->id);

        expect(AppPushToken::query()->pluck('id')->all())->toEqualCanonicalizing([$this->second->id, $this->betos->id]);
    });
});
