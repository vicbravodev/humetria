<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\OpenStoreReviewAccess;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Http\Controllers\Api\InvitationController;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\StoreReview;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

mutates(OpenStoreReviewAccess::class, StoreReview::class, InvitationController::class);

/*
 * The access of the stores' reviewers (contract docs/api/registro-e-inicio.md §2.3): Google and Apple need to enter the app
 * during a review that may take days, from several phones. A fixed code, set only in the platform's environment, issues each
 * time a new invitation for one person of one company. Without the three settings, the code is like any other nobody was given.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 15:00:00', 'UTC'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Revisión de tiendas', 'slug' => 'revision-tiendas']);
    workIn($this->tenant);
    $this->reviewer = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Revisor de tiendas']);
    $this->owner = ownerOf($this->tenant);
    config(['worker_access.app.review' => ['code' => 'rv7k-2m9q', 'company' => 'revision-tiendas', 'employee' => $this->reviewer->id]]);
});

function previewReview(string $code = 'RV7K-2M9Q'): TestResponse
{
    return test()->postJson('/api/worker/v1/invitations/preview', ['code' => $code], ['X-App-Version' => '1.0.0']);
}

describe('the review code', function (): void {
    it('opens a new invitation of the reviewer, as a person types it, and hands its token', function (string $typed): void {
        $response = previewReview($typed)->assertOk();
        $link = WorkerAccessLink::query()->where('employee_id', $this->reviewer->id)->sole();

        expect($response->json('company.slug'))->toBe('revision-tiendas')
            ->and($response->json('person'))->toBe(['firstName' => 'Revisor'])
            ->and($response->json('token'))->toBe(WorkerAccessLink::tokenFor($link->id))
            ->and($link->kind)->toBe(LinkKind::Issued)
            ->and($link->issued_by)->toBe($this->owner->id)
            ->and($link->used_at)->toBeNull();
    })->with(['as shown' => ['RV7K-2M9Q'], 'small, with spaces' => [' rv7k 2m9q ']]);

    it('serves again after a week, each time with a new invitation', function (): void {
        $first = previewReview()->assertOk()->json('token');
        $this->travel(8)->days();
        $second = previewReview()->assertOk()->json('token');

        expect($second)->not->toBe($first)
            ->and(WorkerAccessLink::query()->where('employee_id', $this->reviewer->id)->count())->toBe(2);
    });

    it('is like a code nobody was given when a setting is missing or points to nobody who may enter', function (Closure $spoil): void {
        $spoil($this);

        previewReview()->assertStatus(410)->assertExactJson(['code' => 'invitation_unusable']);
        expect(WorkerAccessLink::query()->count())->toBe(0);
    })->with([
        'no code' => [fn () => config(['worker_access.app.review.code' => ''])],
        'a code that cannot be a code' => [fn () => config(['worker_access.app.review.code' => 'UUUU-UUUU'])],
        'no company' => [fn () => config(['worker_access.app.review.company' => ''])],
        'an unknown company' => [fn () => config(['worker_access.app.review.company' => 'nadie'])],
        'no person' => [fn () => config(['worker_access.app.review.employee' => ''])],
        'a person of another company' => [fn () => config(['worker_access.app.review.employee' => EmployeeFactory::new()->create(['tenant_id' => Tenant::factory()])->id])],
        'a person who left' => [fn (object $test) => $test->reviewer->update(['deactivated_at' => now()])],
        'a company where nobody issues invitations' => [fn () => Illuminate\Support\Facades\DB::table('model_has_roles')->delete()],
        'a blocked company' => [fn (object $test) => $test->tenant->forceFill(['restriction' => App\Modules\Tenancy\Enums\TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save()],
    ]);

    it('is not another code: a code one letter away answers 410', function (): void {
        previewReview('RV7K-2M9R')->assertStatus(410);
    });

    it('never logs the code, only the invitation it issued', function (): void {
        $lines = [];
        Log::listen(function (MessageLogged $log) use (&$lines): void {
            $lines[] = [$log->message, $log->context];
        });

        previewReview()->assertOk();
        $link = WorkerAccessLink::query()->sole();

        expect(collect($lines)->firstWhere(0, 'worker_access.review_access_opened')[1] ?? null)->toBe(['link_id' => $link->id])
            ->and(json_encode($lines))->not->toContain('RV7K2M9Q')->not->toContain('RV7K-2M9Q');
    });
});

it('is off out of the box', function (): void {
    expect((require config_path('worker_access.php'))['app']['review'])->toBe(['code' => '', 'company' => '', 'employee' => '']);
});
