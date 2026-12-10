<?php

declare(strict_types=1);

use App\Modules\Notifications\Actions\ForgetAppPushTokens;
use App\Modules\Notifications\Actions\ForgetSubscriptions;
use App\Modules\Notifications\Actions\StoreAppPushToken;
use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Jobs\DeliverPush;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Support\PushNotifier;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Events\WorkerAccessRevoked;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Minishlink\WebPush\VAPID;
use Tests\Support\SoftDeviceKey;

mutates(ForgetSubscriptions::class);

/*
 * Company A reads, deletes and notifies none of company B's subscriptions, by query, by address and by event.
 */
beforeEach(function (): void {
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    $this->b = Tenant::factory()->create(['slug' => 'beta']);
    $this->anaOfA = EmployeeFactory::new()->create(['tenant_id' => $this->a->id]);
    $this->betoOfB = EmployeeFactory::new()->create(['tenant_id' => $this->b->id]);
    $this->ofA = PushSubscription::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->anaOfA->id]);
    $keys = VAPID::createVapidKeys();
    config(['services.vapid' => ['public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'subject' => 'mailto:soporte@humetria.com']]);
});

it('does not read the subscriptions of another company, nor forget them', function (): void {
    workIn($this->b);

    expect(PushSubscription::query()->count())->toBe(0)
        ->and(resolve(ForgetSubscriptions::class)->handle($this->anaOfA->id, null, 'revoked'))->toBe(0)
        ->and(resolve(ForgetSubscriptions::class)->handle($this->anaOfA->id, $this->ofA->endpoint, 'unsubscribed'))->toBe(0);

    workIn($this->a);
    expect(PushSubscription::query()->count())->toBe(1);
});

it('does not let the session of A do anything in B', function (): void {
    asPerson($this->anaOfA->id);

    $this->deleteJson(route('portal.push.destroy', 'beta'), ['endpoint' => $this->ofA->endpoint])->assertUnauthorized();

    workIn($this->a);
    expect(PushSubscription::query()->count())->toBe(1);
});

it('does not delete the address of A with the session of B: 204 and the row stays', function (): void {
    $slug = asPerson($this->betoOfB->id);

    $this->deleteJson(route('portal.push.destroy', $slug), ['endpoint' => $this->ofA->endpoint])->assertNoContent();

    workIn($this->a);
    expect(PushSubscription::query()->count())->toBe(1);
});

it('does not move an address of A when B subscribes with the same one: each company has its own row', function (): void {
    $slug = asPerson($this->betoOfB->id);

    $this->postJson(route('portal.push.store', $slug), ['endpoint' => $this->ofA->endpoint, 'keys' => ['p256dh' => str_repeat('a', 87), 'auth' => str_repeat('b', 22)]])->assertNoContent();

    workIn($this->a);
    expect(PushSubscription::query()->sole()->employee_id)->toBe($this->anaOfA->id);
    workIn($this->b);
    expect(PushSubscription::query()->sole()->employee_id)->toBe($this->betoOfB->id);
});

it('answers 404 to a company that does not exist', function (): void {
    asPerson($this->anaOfA->id);

    $this->deleteJson(route('portal.push.destroy', 'nobody'), ['endpoint' => $this->ofA->endpoint])->assertNotFound();
});

it('does not touch the rows of A when access is revoked in B', function (): void {
    workIn($this->b);

    event(new WorkerAccessRevoked($this->anaOfA->id, 'reissued'));

    workIn($this->a);
    expect(PushSubscription::query()->count())->toBe(1);
});

it('queues nothing in B for a person of A', function (): void {
    Queue::fake();
    workIn($this->b);

    resolve(PushNotifier::class)->notify($this->anaOfA->id, PushKind::MarkReviewed);

    Queue::assertNotPushed(DeliverPush::class);
});

describe('the installed app', function (): void {
    beforeEach(function (): void {
        $this->tokenOfA = AppPushToken::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->anaOfA->id]);
    });

    it('does not read the tokens of another company, nor forget them', function (): void {
        workIn($this->b);

        expect(AppPushToken::query()->count())->toBe(0)
            ->and(resolve(ForgetAppPushTokens::class)->handle($this->anaOfA->id, null, 'revoked'))->toBe(0)
            ->and(resolve(ForgetAppPushTokens::class)->handle($this->anaOfA->id, $this->tokenOfA->credential_id, 'unsubscribed'))->toBe(0);

        workIn($this->a);
        expect(AppPushToken::query()->count())->toBe(1);
    });

    it('does not take the token of A when a phone of B registers the same one: each company has its own row', function (): void {
        workIn($this->b);
        resolve(StoreAppPushToken::class)->handle($this->betoOfB->id, (string) Str::uuid(), AppPlatform::Ios, $this->tokenOfA->token);

        expect(AppPushToken::query()->withoutGlobalScopes()->where('token', $this->tokenOfA->token)->count())->toBe(2);
    });

    it('does not let the session of an app of A reach B: 404 and nothing is kept', function (): void {
        workIn($this->a);
        $key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->anaOfA->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
        $session = AppSessions::open($key)['token'];

        $this->putJson('/api/worker/v1/companies/beta/push', ['platform' => 'ios', 'token' => str_repeat('a', 64)], ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.$session])->assertNotFound();
        $this->deleteJson('/api/worker/v1/companies/beta/push', [], ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.$session])->assertNotFound();

        expect(AppPushToken::query()->withoutGlobalScopes()->count())->toBe(1);
    });

    it('notifies none of the phones of another company', function (): void {
        $apple = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($apple, $pem);
        config(['services.apns' => ['key_id' => 'K', 'team_id' => 'T', 'private_key' => $pem, 'bundle_id' => 'mx.humetria.app', 'environment' => 'production']]);
        Queue::fake();
        workIn($this->b);

        resolve(PushNotifier::class)->notify($this->anaOfA->id, PushKind::MarkReviewed);

        Queue::assertNothingPushed();
    });
});
