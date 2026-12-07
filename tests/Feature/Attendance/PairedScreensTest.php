<?php

declare(strict_types=1);

use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Data\PairedScreen;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\CookiePairedScreens;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

mutates(CookiePairedScreens::class);

/*
 * The screen of a center paired with this tablet, as other modules read it (spec «Firma por documento» §10): only a screen of the
 * company in use, opened and not revoked, of a center in use, that RH allowed to take marks with a badge; anything else, null.
 */
const PAIRED_SECRET = 'the-secret-of-a-paired-screen-0123456789abcdef';

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'token_hash' => KioskDevice::hashToken(PAIRED_SECRET), 'activated_at' => now(), 'may_punch' => true]);
});

function pairedRequest(?string $secret = PAIRED_SECRET): Request
{
    return Request::create('/a/acme/sign', 'GET', cookies: $secret === null ? [] : [PairedScreens::COOKIE => $secret]);
}

it('names the screen of the cookie and its center', function (): void {
    expect(resolve(PairedScreens::class)->current(pairedRequest()))->toEqual(new PairedScreen($this->kiosk->id, $this->plant->id));
});

it('names no screen', function (Closure $arrange): void {
    expect(resolve(PairedScreens::class)->current($arrange($this)))->toBeNull();
})->with([
    'without the cookie' => [fn (): Request => pairedRequest(null)],
    'with an unknown cookie' => [fn (): Request => pairedRequest('not-a-screen')],
    'of a revoked screen' => [function (object $test): Request {
        $test->kiosk->update(['revoked_at' => now()]);

        return pairedRequest();
    }],
    'of a screen not allowed to take marks' => [function (object $test): Request {
        $test->kiosk->update(['may_punch' => false]);

        return pairedRequest();
    }],
    'of an archived center' => [function (object $test): Request {
        $test->plant->update(['archived_at' => now()]);

        return pairedRequest();
    }],
    'of a company without the registro de jornada' => [function (object $test): Request {
        resolve(CompanyModules::class)->syncPlan($test->tenant->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));

        return pairedRequest();
    }],
]);
