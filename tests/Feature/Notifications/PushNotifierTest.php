<?php

declare(strict_types=1);

use App\Modules\Notifications\Enums\AppPlatform;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Jobs\DeliverAppPush;
use App\Modules\Notifications\Jobs\DeliverPush;
use App\Modules\Notifications\Models\AppPushToken;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Support\PushNotifier;
use App\Modules\Tenancy\Exceptions\NoCurrentTenant;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;

mutates(PushNotifier::class);

/*
 * «Registro de jornada»: the notifier sends a job per phone of the person, with nothing to say: it has no place to put content.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $this->beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $keys = VAPID::createVapidKeys();
    config(['services.vapid' => ['public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'subject' => 'mailto:soporte@humetria.com']]);
    Queue::fake();
});

it('sends a job for each phone of the person and none for another person', function (): void {
    $phones = PushSubscription::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]);

    resolve(PushNotifier::class)->notify($this->ana->id, PushKind::CorrectionResolved);

    Queue::assertPushed(DeliverPush::class, 2);
    foreach ($phones as $phone) {
        Queue::assertPushed(DeliverPush::class, fn (DeliverPush $job): bool => $job->subscriptionId === $phone->id && $job->tenantId === $this->tenant->id && $job->kind === PushKind::CorrectionResolved);
    }
});

it('sends nothing for a person with no phone', function (): void {
    resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

    Queue::assertNothingPushed();
});

it('sends nothing, saying so, when the keys are missing', function (): void {
    config(['services.vapid.public_key' => null]);
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    Log::spy();

    resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->with('push.unconfigured', ['reason' => 'missing_keys'])->once();
});

it('refuses a subject that is not mailto: or https://, and takes one that is', function (string $subject, bool $sends): void {
    config(['services.vapid.subject' => $subject]);
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    Log::spy();

    resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

    $sends ? Queue::assertPushed(DeliverPush::class) : Queue::assertNothingPushed();
    if (! $sends) {
        Log::shouldHaveReceived('warning')->with('push.unconfigured', ['reason' => 'subject_invalid'])->once();
    }
})->with([
    'http' => ['http://x', false],
    'an email without mailto' => ['x@y', false],
    'empty' => ['', false],
    'mailto' => ['mailto:a@b', true],
    'https' => ['https://humetria.com', true],
]);

it('does not notify the demo company: nothing leaves it', function (): void {
    $demo = Tenant::factory()->demo()->create();
    workIn($demo);
    $person = EmployeeFactory::new()->create(['tenant_id' => $demo->id]);
    PushSubscription::factory()->create(['tenant_id' => $demo->id, 'employee_id' => $person->id]);
    Log::spy();

    resolve(PushNotifier::class)->notify($person->id, PushKind::MarkReviewed);

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('debug')->with('push.demo_blocked')->once();
});

// The fake queue does not wait for a commit (the real one does, by this interface), so what is checked is that the job asks for it.
it('waits for the commit of the transaction that said it: if that is undone, nothing is sent', function (): void {
    expect(new DeliverPush($this->tenant->id, 'any', PushKind::MarkReviewed))->toBeInstanceOf(ShouldQueueAfterCommit::class);
});

it('fails outside a company', function (): void {
    Context::forget('tenant_id');

    expect(fn () => resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed))->toThrow(NoCurrentTenant::class);
});

it('has no parameter for content: it takes the person and nothing else', function (): void {
    expect((new ReflectionMethod(PushNotifier::class, 'notify'))->getNumberOfParameters())->toBe(2);
});

describe('the installed app', function (): void {
    beforeEach(function (): void {
        $apple = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($apple, $applePem);
        config(['services.apns' => ['key_id' => 'ABC123DEFG', 'team_id' => '2U3D87N9YL', 'private_key' => $applePem, 'bundle_id' => 'mx.humetria.app', 'environment' => 'production']]);
        config(['services.fcm.credentials' => json_encode(['project_id' => 'humetria', 'client_email' => 'push@humetria.iam.gserviceaccount.com', 'private_key' => 'any'])]);
        $this->iphone = AppPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->android = AppPushToken::factory()->android()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        AppPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]);
    });

    it('sends a job for each phone of the person with the app, besides the web ones, and none for another person', function (): void {
        $web = PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

        resolve(PushNotifier::class)->notify($this->ana->id, PushKind::OvertimeReviewed);

        Queue::assertPushed(DeliverPush::class, fn (DeliverPush $job): bool => $job->subscriptionId === $web->id);
        Queue::assertPushed(DeliverAppPush::class, 2);
        foreach ([$this->iphone, $this->android] as $phone) {
            Queue::assertPushed(DeliverAppPush::class, fn (DeliverAppPush $job): bool => $job->tokenId === $phone->id && $job->tenantId === $this->tenant->id && $job->kind === PushKind::OvertimeReviewed);
        }
    });

    it('still reaches the app when the web push is not set up', function (): void {
        config(['services.vapid.public_key' => null]);

        resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

        Queue::assertPushed(DeliverAppPush::class, 2);
        Queue::assertNotPushed(DeliverPush::class);
    });

    it('sends nothing through a service that is not set up, saying so, and still through the other', function (string $missing, string $reason, AppPlatform $still): void {
        config([$missing => null]);
        Log::spy();

        resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

        Queue::assertPushed(DeliverAppPush::class, 1);
        Queue::assertPushed(DeliverAppPush::class, fn (DeliverAppPush $job): bool => $job->tokenId === ($still === AppPlatform::Ios ? $this->iphone->id : $this->android->id));
        Log::shouldHaveReceived('warning')->with('push.unconfigured', ['reason' => $reason])->once();
    })->with([
        'Apple' => ['services.apns.private_key', 'apns_missing', AppPlatform::Android],
        'Google' => ['services.fcm.credentials', 'fcm_missing', AppPlatform::Ios],
    ]);

    it('does not read a service\'s setting when the people have no phone of it', function (): void {
        config(['services.fcm.credentials' => null]);
        $this->android->delete();
        Log::spy();

        resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

        Queue::assertPushed(DeliverAppPush::class, 1);
        Log::shouldNotHaveReceived('warning', ['push.unconfigured', ['reason' => 'fcm_missing']]);
    });

    it('sends the same notice to several people at once', function (): void {
        resolve(PushNotifier::class)->notifyEach([$this->ana->id, $this->beto->id], PushKind::SurveyPending);

        Queue::assertPushed(DeliverAppPush::class, 3);
    });

    it('does not notify the app in the demo company either', function (): void {
        $demo = Tenant::factory()->demo()->create();
        workIn($demo);
        $person = EmployeeFactory::new()->create(['tenant_id' => $demo->id]);
        AppPushToken::factory()->create(['tenant_id' => $demo->id, 'employee_id' => $person->id]);

        resolve(PushNotifier::class)->notify($person->id, PushKind::MarkReviewed);

        Queue::assertNothingPushed();
    });

    it('waits for the commit of the transaction that said it', function (): void {
        expect(new DeliverAppPush($this->tenant->id, 'any', PushKind::MarkReviewed))->toBeInstanceOf(ShouldQueueAfterCommit::class);
    });
});

it('reads no phone of the installed app, and says nothing of it, while neither Apple nor Google is set up', function (): void {
    config(['services.apns.private_key' => null, 'services.fcm.credentials' => null]);
    AppPushToken::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    Log::spy();

    resolve(PushNotifier::class)->notify($this->ana->id, PushKind::MarkReviewed);

    Queue::assertNotPushed(DeliverAppPush::class);
    Log::shouldNotHaveReceived('warning', ['push.unconfigured', ['reason' => 'apns_missing']]);
});
