<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\CreateAccessLink;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Http\Controllers\Api\InvitationController;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\AppInvitations;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

mutates(InvitationController::class, AppInvitations::class, CreateAccessLink::class, WorkerAccessLink::class);

/*
 * The short code of an invitation (contract docs/api/registro-e-inicio.md §2.1): the same invitation as its link, written in 8
 * letters and digits for whoever cannot tap the link. It opens what the link opens, once, within its time.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte', 'slug' => 'aceros']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Mariana Ríos']);
    $this->owner = ownerOf($this->tenant);
});

/** A link RH issued to Ana now, as RH issues it: with its code. */
function issuedWithCode(object $test): WorkerAccessLink
{
    workIn($test->tenant);

    return resolve(CreateAccessLink::class)->handle($test->ana->id, LinkKind::Issued, $test->owner->id)[0];
}

function previewCode(string $code): TestResponse
{
    return test()->postJson('/api/worker/v1/invitations/preview', ['code' => $code], ['X-App-Version' => '1.0.0']);
}

describe('the code of a link', function (): void {
    it('is 8 letters and digits of Crockford\'s base 32, the same for the same link and another for another', function (): void {
        $id = (string) Str::uuid();

        expect(WorkerAccessLink::codeFor($id))->toMatch('/^[0-9A-HJKMNP-TV-Z]{8}$/')
            ->and(WorkerAccessLink::codeFor($id))->toBe(WorkerAccessLink::codeFor($id))
            ->and(WorkerAccessLink::codeFor((string) Str::uuid()))->not->toBe(WorkerAccessLink::codeFor($id));
    });

    it('is derived from the link and the app key, never stored in clear', function (): void {
        $link = issuedWithCode($this);
        $code = WorkerAccessLink::codeFor($link->id);

        expect($link->code_hash)->toBe(WorkerAccessLink::hashCode($code))
            ->and($link->code())->toBe(substr($code, 0, 4).'-'.substr($code, 4))
            ->and(json_encode(WorkerAccessLink::query()->toBase()->get()))->not->toContain($code);

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        expect($link->code())->toBeNull();
    });

    it('reads what a person types: small letters, spaces, a dash, and O, I or L for 0 and 1', function (string $typed, ?string $read): void {
        expect(WorkerAccessLink::normalizeCode($typed))->toBe($read);
    })->with([
        'as shown' => ['K7Q4-MP2X', 'K7Q4MP2X'],
        'small, with spaces' => [' k7q4 mp2x ', 'K7Q4MP2X'],
        'O for zero' => ['O1Q4-MP2X', '01Q4MP2X'],
        'I and L for one' => ['I7L4-MP2X', '1714MP2X'],
        'too short' => ['K7Q4-MP2', null],
        'too long' => ['K7Q4-MP2XA', null],
        'a U, never written' => ['K7Q4-MP2U', null],
        'a sign' => ['K7Q4*MP2X', null],
        'empty' => ['', null],
    ]);

    it('is only for the links RH issues: the ones a person asks for carry none', function (): void {
        workIn($this->tenant);
        [$requested] = resolve(CreateAccessLink::class)->handle($this->ana->id, LinkKind::Requested);

        expect($requested->code_hash)->toBeNull()->and($requested->code())->toBeNull();
    });

    it('never repeats the code of a link that may still open: the new link takes another id', function (): void {
        $taken = (string) Str::uuid();
        $free = (string) Str::uuid();
        WorkerAccessLink::factory()->create(['id' => $taken, 'tenant_id' => Tenant::factory(), 'code_hash' => WorkerAccessLink::hashCode(WorkerAccessLink::codeFor($taken))]);
        Str::createUuidsUsingSequence([$taken, $free]);

        $link = issuedWithCode($this);
        Str::createUuidsNormally();

        expect($link->id)->toBe($free);
    });

    it('may repeat the code of a link that no longer opens', function (Closure $spend): void {
        $old = (string) Str::uuid();
        $spent = WorkerAccessLink::factory()->create(['id' => (string) Str::uuid(), 'tenant_id' => Tenant::factory(), 'code_hash' => WorkerAccessLink::hashCode(WorkerAccessLink::codeFor($old))]);
        $spend($spent);
        Str::createUuidsUsingSequence([$old]);

        $link = issuedWithCode($this);
        Str::createUuidsNormally();

        expect($link->id)->toBe($old);
    })->with([
        'used' => [fn (WorkerAccessLink $link) => $link->update(['used_at' => now()])],
        'revoked' => [fn (WorkerAccessLink $link) => $link->update(['revoked_at' => now()])],
        'expired' => [fn (WorkerAccessLink $link) => $link->update(['expires_at' => now()->subSecond()])],
    ]);
});

describe('the app opens an invitation by its code', function (): void {
    it('shows the company, the first name and a challenge, and hands the invitation\'s token to go on as with the link, without spending it', function (): void {
        $link = issuedWithCode($this);

        $response = previewCode((string) $link->code())->assertOk();

        expect($response->json('company.slug'))->toBe('aceros')
            ->and($response->json('challengeExpiresAt'))->toBe('2026-12-07T15:05:00Z')
            ->and($response->json('token'))->toBe(WorkerAccessLink::tokenFor($link->id))
            ->and($response->json('person'))->toBe(['firstName' => 'Mariana'])
            ->and($response->getContent())->not->toContain('Ríos')
            ->and($link->refresh()->used_at)->toBeNull();

        $this->postJson('/api/worker/v1/invitations/preview', ['token' => $response->json('token')], ['X-App-Version' => '1.0.0'])->assertOk();
    });

    it('takes the code as a person types it', function (): void {
        $link = issuedWithCode($this);

        previewCode(' '.strtolower(str_replace('-', ' ', (string) $link->code())).' ')->assertOk();
    });

    it('never hands a token to who opened with the link: they already have it', function (): void {
        $link = issuedWithCode($this);

        $this->postJson('/api/worker/v1/invitations/preview', ['token' => WorkerAccessLink::tokenFor($link->id)], ['X-App-Version' => '1.0.0'])
            ->assertOk()->assertJsonMissingPath('token');
    });

    it('answers the same 410 whatever makes the code unusable', function (Closure $spoil): void {
        $link = issuedWithCode($this);
        $code = (string) $link->code();
        $spoil($this, $link);

        previewCode($code)->assertStatus(410)->assertExactJson(['code' => 'invitation_unusable']);
    })->with([
        'used' => [fn (object $test, WorkerAccessLink $link) => $link->update(['used_at' => now()])],
        'expired' => [fn (object $test) => $test->travel(48)->hours()],
        'revoked' => [fn (object $test, WorkerAccessLink $link) => $link->update(['revoked_at' => now()])],
        'replaced by a new invitation' => [fn (object $test) => issuedWithCode($test)],
        'person who left' => [fn (object $test) => $test->ana->update(['deactivated_at' => now()])],
        'blocked company' => [fn (object $test) => $test->tenant->forceFill(['restriction' => App\Modules\Tenancy\Enums\TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save()],
    ]);

    it('answers the same 410 to a code nobody was given and to one that cannot be a code', function (string $code): void {
        issuedWithCode($this);

        previewCode($code)->assertStatus(410)->assertExactJson(['code' => 'invitation_unusable']);
    })->with(['unknown' => ['ZZZZ-ZZZZ'], 'malformed' => ['UUUU-UUUU'], 'short' => ['K7Q4']]);

    it('answers invalid_request to a body with both the token and the code, or a code that is not text', function (array $body): void {
        $this->postJson('/api/worker/v1/invitations/preview', $body, ['X-App-Version' => '1.0.0'])->assertStatus(422)->assertExactJson(['code' => 'invalid_request']);
    })->with([
        'both' => [['token' => 'invitation-token', 'code' => 'K7Q4-MP2X']],
        'not a string' => [['code' => ['K7Q4-MP2X']]],
        'too long' => [['code' => str_repeat('A', 21)]],
    ]);

    it('stops an address at the 11th code in a minute', function (): void {
        foreach (range(1, 10) as $try) {
            previewCode('ZZZZ-ZZZ'.$try % 10)->assertStatus(410);
        }

        previewCode('ZZZZ-ZZZZ')->assertStatus(429)->assertExactJson(['code' => 'too_many_requests']);
    });

    it('stops every code past the platform\'s minute, whatever the address', function (): void {
        config(['worker_access.app.code_tries_per_minute' => 3]);
        foreach (range(1, 3) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$try}"]);
            previewCode('ZZZZ-ZZZZ')->assertStatus(410);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
        previewCode('ZZZZ-ZZZZ')->assertStatus(429);
    });

    it('lets 300 codes a minute through the platform out of the box', function (): void {
        expect(config('worker_access.app.code_tries_per_minute'))->toBe(300);
    });

    it('never logs the code nor the token it hands, only the link and how it was opened', function (): void {
        $link = issuedWithCode($this);
        $lines = [];
        Log::listen(function (MessageLogged $log) use (&$lines): void {
            $lines[] = [$log->message, $log->context];
        });

        $response = previewCode((string) $link->code())->assertOk();

        expect(collect($lines)->firstWhere(0, 'worker_access.invitation_previewed')[1] ?? null)->toBe(['link_id' => $link->id, 'via' => 'code'])
            ->and(json_encode($lines))->not->toContain(WorkerAccessLink::codeFor($link->id))->not->toContain((string) $response->json('token'));
    });
});
