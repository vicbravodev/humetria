<?php

declare(strict_types=1);

use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Jobs\DeliverPush;
use App\Modules\Notifications\Listeners\NotifySurveyPending;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Support\PushNotifier;
use App\Modules\Surveys\Events\SurveyInvitationsSent;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Notifications\PushSubscriptionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;
use Tests\Support\PushPayload;

mutates(NotifySurveyPending::class, PushNotifier::class);

/*
 * «Tiene una encuesta pendiente»: whoever a survey's link just went out to gets a notice on each phone. It says only its kind: never
 * the survey, its name, the application, a question nor how it is answered. The portal shows the survey once the app opens.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Zapata']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Lucía Ramírez']);
    $this->beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $this->carla = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $keys = VAPID::createVapidKeys();
    config(['services.vapid' => ['public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'subject' => 'mailto:soporte@humetria.com']]);
    $this->applicationId = (string) Illuminate\Support\Str::uuid();
});

it('notifies each phone of each person invited, and nobody else', function (): void {
    Queue::fake();
    $anaPhones = PushSubscription::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $betoPhone = PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]);
    $carlaPhone = PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->carla->id]);

    event(new SurveyInvitationsSent($this->tenant->id, $this->applicationId, [$this->ana->id, $this->beto->id]));

    Queue::assertPushed(DeliverPush::class, 3);
    foreach ([...$anaPhones, $betoPhone] as $phone) {
        Queue::assertPushed(DeliverPush::class, fn (DeliverPush $job): bool => $job->subscriptionId === $phone->id && $job->tenantId === $this->tenant->id && $job->kind === PushKind::SurveyPending);
    }
    Queue::assertNotPushed(DeliverPush::class, fn (DeliverPush $job): bool => $job->subscriptionId === $carlaPhone->id);
});

it('sends a body that says only its kind: nothing of the survey, the application, the person nor the company', function (): void {
    Http::fake(['*' => Http::response('', 201)]);
    $pair = PushSubscriptionFactory::keyPair();
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'p256dh' => $pair['public'], 'auth' => $pair['auth']]);

    event(new SurveyInvitationsSent($this->tenant->id, $this->applicationId, [$this->ana->id]));

    [[$request]] = Http::recorded();
    $everything = json_encode($request->headers(), JSON_THROW_ON_ERROR).$request->body().$request->url();
    expect(PushPayload::read($request->body(), $pair))->toBe('{"kind":"survey_pending"}')
        ->and($everything)->not->toContain($this->applicationId)->not->toContain($this->tenant->id)->not->toContain($this->ana->id)
        ->not->toContain('Ana')->not->toContain('Zapata')->not->toContain('survey')->not->toContain('kind');
});

it('sends nothing to whoever has no phone subscribed', function (): void {
    Queue::fake();

    event(new SurveyInvitationsSent($this->tenant->id, $this->applicationId, [$this->ana->id, $this->beto->id]));

    Queue::assertNothingPushed();
});

it('does not notify the demo company: nothing leaves it', function (): void {
    Queue::fake();
    $demo = Tenant::factory()->demo()->create();
    workIn($demo);
    $person = EmployeeFactory::new()->create(['tenant_id' => $demo->id]);
    PushSubscription::factory()->create(['tenant_id' => $demo->id, 'employee_id' => $person->id]);
    Log::spy();

    event(new SurveyInvitationsSent($demo->id, $this->applicationId, [$person->id]));

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('debug')->with('push.demo_blocked')->once();
});

it('looks the phones of a whole send up at once, and says once that the keys are missing', function (): void {
    Queue::fake();
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]);
    Log::spy();
    config(['services.vapid.public_key' => null]);

    event(new SurveyInvitationsSent($this->tenant->id, $this->applicationId, [$this->ana->id, $this->beto->id, $this->carla->id]));

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->with('push.unconfigured', ['reason' => 'missing_keys'])->once();
});

it('reads the phones of a whole send in one query', function (): void {
    Queue::fake();
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id]);
    $people = [$this->ana->id, $this->beto->id, $this->carla->id];

    $this->expectsDatabaseQueryCount(2); // the company (is it the demo?) and the phones
    event(new SurveyInvitationsSent($this->tenant->id, $this->applicationId, $people));

    Queue::assertPushed(DeliverPush::class, 2);
});
