<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\ActivateKioskByCode;
use App\Modules\Attendance\Actions\ActivateKioskDevice;
use App\Modules\Attendance\Actions\IssueKioskCode;
use App\Modules\Attendance\Actions\IssueKioskDevice;
use App\Modules\Attendance\Actions\ReissueKioskDevice;
use App\Modules\Attendance\Actions\RevokeKioskDevice;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

mutates(IssueKioskCode::class, ActivateKioskByCode::class);

/*
 * A tablet without a camera opens its QR screen by typing six digits instead of opening the link: a code of one use, good
 * for 10 minutes and 5 tries in its company, of which only an HMAC is kept. Whatever fails, the tablet is told the same.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    $this->center = WorkCenterFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Planta Norte']);
    workIn($this->tenant);
});

/**
 * A new screen's link token and its code.
 *
 * @return array{string, string}
 */
function screenWithCode(): array
{
    $link = resolve(IssueKioskDevice::class)->handle(test()->center->id, 'Entrada');

    return [$link, resolve(IssueKioskCode::class)->handle($link) ?? throw new LogicException('No code.')];
}

/** A code of six digits that is not `$code`. */
function wrongCode(string $code): string
{
    return sprintf('%06d', ((int) $code + 1) % 1_000_000);
}

describe('the code', function (): void {
    it('is six digits, kept only as a keyed hash of the company with when it ends, logging ids only', function (): void {
        $link = resolve(IssueKioskDevice::class)->handle($this->center->id, 'Entrada');
        $kiosk = KioskDevice::query()->sole();
        Log::spy();

        $code = resolve(IssueKioskCode::class)->handle($link);

        $row = json_encode(DB::table('attendance_kiosk_devices')->first(), JSON_THROW_ON_ERROR);
        expect($code)->toMatch('/^\d{6}$/')
            ->and($kiosk->fresh())->code_hash->toBe(hash_hmac('sha256', "{$this->tenant->id}|{$code}", config()->string('app.key')))
            ->code_expires_at->toEqual(now()->addMinutes(10))->code_tries->toBe(0)
            ->and($row)->not->toContain('"'.$code.'"');
        Log::shouldHaveReceived('info')->once()->with('attendance.kiosk_code_issued', ['kiosk_id' => $kiosk->id]);
    });

    it('is not given for a link already opened, revoked or unknown', function (): void {
        $opened = resolve(IssueKioskDevice::class)->handle($this->center->id, 'Entrada');
        resolve(ActivateKioskDevice::class)->handle($opened);
        $revoked = resolve(IssueKioskDevice::class)->handle($this->center->id, 'Comedor');
        resolve(RevokeKioskDevice::class)->handle(KioskDevice::query()->where('name', 'Comedor')->sole()->id);

        expect(resolve(IssueKioskCode::class)->handle($opened))->toBeNull()
            ->and(resolve(IssueKioskCode::class)->handle($revoked))->toBeNull()
            ->and(resolve(IssueKioskCode::class)->handle('unknown'))->toBeNull()
            ->and(KioskDevice::query()->whereNotNull('code_hash')->count())->toBe(0);
    });

    it('opens the screen once, swapping it for a secret only the cookie keeps; the link dies with it', function (): void {
        [$link, $code] = screenWithCode();
        $kiosk = KioskDevice::query()->sole();
        Log::spy();

        $secret = resolve(ActivateKioskByCode::class)->handle($code);

        expect($secret)->toBeString()
            ->and(strlen((string) $secret))->toBeGreaterThanOrEqual(40)
            ->and($kiosk->fresh())->token_hash->toBe(hash('sha256', (string) $secret))->activated_at->not->toBeNull()->code_hash->toBeNull()->code_expires_at->toBeNull()
            ->and(KioskDevice::findActive((string) $secret)?->id)->toBe($kiosk->id)
            ->and(resolve(ActivateKioskByCode::class)->handle($code))->toBeNull()
            ->and(resolve(ActivateKioskDevice::class)->handle($link))->toBeNull();
        Log::shouldHaveReceived('info')->once()->with('attendance.kiosk_activated', ['kiosk_id' => $kiosk->id, 'via' => 'code']);
    });

    it('dies when the link is opened, the link is issued again or the screen is revoked', function (Closure $kill): void {
        [$link, $code] = screenWithCode();

        $kill($link, KioskDevice::query()->sole()->id);

        expect(resolve(ActivateKioskByCode::class)->handle($code))->toBeNull()
            ->and(KioskDevice::query()->sole()->code_hash)->toBeNull();
    })->with([
        'link opened' => [fn (string $link) => resolve(ActivateKioskDevice::class)->handle($link)],
        'link issued again' => [fn (string $link, string $id) => resolve(ReissueKioskDevice::class)->handle($id)],
        'revoked' => [fn (string $link, string $id) => resolve(RevokeKioskDevice::class)->handle($id)],
    ]);

    it('voids the code before when a new one is given', function (): void {
        [$link, $first] = screenWithCode();
        $second = resolve(IssueKioskCode::class)->handle($link);

        expect($second)->not->toBe($first)
            ->and(resolve(ActivateKioskByCode::class)->handle($first))->toBeNull()
            ->and(resolve(ActivateKioskByCode::class)->handle((string) $second))->toBeString();
    });

    it('lasts 10 minutes', function (int $seconds, bool $opens): void {
        [, $code] = screenWithCode();
        $this->travel($seconds)->seconds();

        expect(resolve(ActivateKioskByCode::class)->handle($code) !== null)->toBe($opens);
    })->with([
        'at 9:59' => [599, true],
        'at 10:00' => [600, false],
    ]);

    it('takes 5 tries in its company, counted before comparing: the sixth is refused even when right', function (int $wrong, bool $opens): void {
        [, $code] = screenWithCode();

        foreach (range(1, $wrong) as $ignored) {
            expect(resolve(ActivateKioskByCode::class)->handle(wrongCode($code)))->toBeNull();
        }

        expect(resolve(ActivateKioskByCode::class)->handle($code) !== null)->toBe($opens);
    })->with([
        'right on the fifth' => [4, true],
        'right on the sixth' => [5, false],
    ]);

    it('counts a try against every code of the company still waiting, whatever is typed', function (): void {
        [, $code] = screenWithCode();
        $kiosk = KioskDevice::query()->sole();

        foreach (['', 'abcdef', '12345', '1234567', wrongCode($code)] as $typed) {
            expect(resolve(ActivateKioskByCode::class)->handle($typed))->toBeNull();
        }

        expect($kiosk->fresh()?->code_tries)->toBe(5)
            ->and(resolve(ActivateKioskByCode::class)->handle($code))->toBeNull();
    });

    it('logs a refusal with no code and no screen', function (): void {
        [, $code] = screenWithCode();
        Log::spy();

        resolve(ActivateKioskByCode::class)->handle(wrongCode($code));

        Log::shouldHaveReceived('warning')->once()->with('attendance.kiosk_code_refused', []);
    });

    it('does not open a screen of an archived center', function (): void {
        [, $code] = screenWithCode();
        $this->center->update(['archived_at' => now()]);

        expect(resolve(ActivateKioskByCode::class)->handle($code))->toBeNull()
            ->and(KioskDevice::query()->sole()->activated_at)->toBeNull();
    });

    it('does not open a screen of another company with its code', function (): void {
        [, $code] = screenWithCode();
        $kiosk = KioskDevice::query()->sole();

        workIn(Tenant::factory()->create());

        expect(resolve(ActivateKioskByCode::class)->handle($code))->toBeNull()
            ->and($kiosk->fresh()?->activated_at)->toBeNull();
    });

    it('gives no secret to the second of two tablets typing the code at once', function (): void {
        [, $code] = screenWithCode();
        $kiosk = KioskDevice::query()->sole();
        $raced = false;
        // The other tablet opens the screen right after this one found the code still waiting.
        DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use ($kiosk, &$raced): void {
            if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'attendance_kiosk_devices')) {
                $raced = true;
                DB::table('attendance_kiosk_devices')->where('id', $kiosk->id)->update(['token_hash' => hash('sha256', 'the other'), 'activated_at' => now(), 'code_hash' => null, 'code_expires_at' => null]);
            }
        });

        expect(resolve(ActivateKioskByCode::class)->handle($code))->toBeNull()
            ->and($kiosk->fresh()?->token_hash)->toBe(hash('sha256', 'the other'));
    });

    it('never writes the code or its hash to the audit trail', function (): void {
        [, $code] = screenWithCode();
        $hash = (string) KioskDevice::query()->sole()->code_hash;
        resolve(ActivateKioskByCode::class)->handle($code);

        expect(AuditEntry::query()->get()->toJson())->not->toContain($code)->not->toContain($hash);
    });
});

describe('the panel', function (): void {
    it('shows RH, once, how to take a new screen to the tablet: the link\'s QR, the code and where to type it', function (string $route): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
        $kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Comedor']);

        $response = $route === 'store'
            ? $this->post(route('tenant.attendance.kiosks.store', 'acme'), ['work_center_id' => $this->center->id, 'name' => 'Comedor'])
            : $this->post(route('tenant.attendance.kiosks.reissue', ['acme', $kiosk->id]));

        $response->assertRedirect();
        $link = (string) session('inertia.flash_data.kioskLink');
        $handoff = session('inertia.flash_data.kioskHandoff');
        $pending = KioskDevice::query()->whereNotNull('code_hash')->sole();
        expect($handoff)->toBeArray()->toHaveKeys(['name', 'qr', 'code', 'codeUrl', 'codeMinutes'])
            ->and($handoff['name'])->toBe('Comedor')
            ->and($handoff['qr'])->toStartWith('data:image/')
            ->and($handoff['code'])->toMatch('/^\d{6}$/')
            ->and($handoff['codeUrl'])->toBe(route('attendance.device.kiosk.code', 'acme'))
            ->and($handoff['codeMinutes'])->toBe(10)
            ->and($pending->token_hash)->toBe(hash('sha256', str($link)->afterLast('/')->toString()));
    })->with(['store', 'reissue']);
});

describe('the tablet', function (): void {
    it('shows the page to type the code, with the company and nothing secret', function (): void {
        screenWithCode();

        $this->get(route('attendance.device.kiosk.code', 'acme'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/kiosk-code')->where('slug', 'acme')->where('company', 'Acme')
                ->where('codeMinutes', 10)->missing('code'));
    });

    it('answers 404 for an unknown company', function (): void {
        $this->get(route('attendance.device.kiosk.code', 'nadie'))->assertNotFound();
    });

    it('opens the screen with a right code: the secret goes to an httpOnly cookie of the company\'s device paths', function (): void {
        [, $code] = screenWithCode();

        $response = $this->from(route('attendance.device.kiosk.code', 'acme'))
            ->post(route('attendance.device.kiosk.redeem', 'acme'), ['activation_code' => substr($code, 0, 3).' '.substr($code, 3)]);

        $response->assertRedirect(route('attendance.device.kiosk.show', 'acme'));
        $cookie = $response->getCookie('attendance_kiosk') ?? throw new LogicException('No cookie.');
        expect($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getPath())->toBe('/a/acme')
            ->and($cookie->getSameSite())->toBe('lax')
            ->and(KioskDevice::query()->sole()->token_hash)->toBe(hash('sha256', $cookie->getValue()));
        $this->withCookie('attendance_kiosk', $cookie->getValue())->get(route('attendance.device.kiosk.show', 'acme'))->assertOk();
    });

    it('tells the tablet the same, and sets no cookie, whatever fails', function (Closure $typed): void {
        [$link, $code] = screenWithCode();

        $this->from(route('attendance.device.kiosk.code', 'acme'))
            ->post(route('attendance.device.kiosk.redeem', 'acme'), ['activation_code' => $typed($code, $link)])
            ->assertRedirect(route('attendance.device.kiosk.code', 'acme'))
            ->assertSessionHasErrors(['activation_code' => 'Ese código no abrió la pantalla. Revise los seis números o pida uno nuevo a Recursos Humanos.'])
            ->assertCookieMissing('attendance_kiosk');
    })->with([
        'wrong' => [fn (string $code) => wrongCode($code)],
        'empty' => [fn () => ''],
        'not digits' => [fn () => 'abcdef'],
        'too long' => [fn () => str_repeat('1', 200)],
        'expired' => [function (string $code) {
            test()->travel(10)->minutes();

            return $code;
        }],
        'used' => [function (string $code) {
            resolve(ActivateKioskByCode::class)->handle($code);

            return $code;
        }],
        'link opened' => [function (string $code, string $link) {
            resolve(ActivateKioskDevice::class)->handle($link);

            return $code;
        }],
        'revoked' => [function (string $code) {
            resolve(RevokeKioskDevice::class)->handle(KioskDevice::query()->sole()->id);

            return $code;
        }],
        'archived center' => [function (string $code) {
            test()->center->update(['archived_at' => now()]);

            return $code;
        }],
        'out of tries' => [function (string $code) {
            foreach (range(1, 5) as $ignored) {
                resolve(ActivateKioskByCode::class)->handle(wrongCode($code));
            }

            return $code;
        }],
    ]);

    it('throttles typing the code strictly, per address and per company, and the page as the other device routes', function (): void {
        expect(Route::getRoutes()->getByName('attendance.device.kiosk.redeem')?->gatherMiddleware())->toContain('throttle:attendance-kiosk-code')
            ->and(Route::getRoutes()->getByName('attendance.device.kiosk.code')?->gatherMiddleware())->toContain('throttle:attendance-device');

        $request = Illuminate\Http\Request::create('/a/acme/screen', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('POST', 'a/{tenant}/screen', []))->bind($request));
        $limits = RateLimiter::limiter('attendance-kiosk-code')?->__invoke($request);

        expect(collect($limits)->map(fn ($limit): array => [$limit->key, $limit->maxAttempts, $limit->decaySeconds])->all())->toBe([
            ['attendance-kiosk-code-ip:203.0.113.9', 5, 60],
            ['attendance-kiosk-code-ip-hour:203.0.113.9', 20, 3600],
            ['attendance-kiosk-code-company:acme', 10, 600],
        ]);
    });

    it('stops an address after 5 codes in a minute', function (): void {
        [, $code] = screenWithCode();

        foreach (range(1, 5) as $ignored) {
            $this->post(route('attendance.device.kiosk.redeem', 'acme'), ['activation_code' => wrongCode($code)])->assertRedirect();
        }

        $this->post(route('attendance.device.kiosk.redeem', 'acme'), ['activation_code' => $code])->assertTooManyRequests();
    });
});
