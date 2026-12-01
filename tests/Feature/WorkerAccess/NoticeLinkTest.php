<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Http\Controllers\NoticeLinkController;
use App\Modules\WorkerAccess\Models\PortalCode;

mutates(NoticeLinkController::class, PortalCode::class);

/*
 * The button of a WhatsApp notice takes its variable only at the end (`/m/{code}`), and the portal pages have the company's slug in
 * the middle (`/me/{slug}/vacations`): the code names one page of one company, the same for everyone, and only redirects. It never
 * opens anything: the page asks for the person's key or session as always.
 */

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->code = PortalCode::for('portal.vacations.show');
    // The request comes from nowhere: no company is current until the code names one.
    workIn(Tenant::factory()->create(['slug' => 'otra']));
});

it('redirects a code to its page of the portal, in its company', function (): void {
    expect(route('worker.notice.short', $this->code))->toBe(rtrim(config()->string('app.url'), '/').'/m/'.$this->code);

    $this->get(route('worker.notice.short', $this->code))->assertRedirect(route('portal.vacations.show', 'acme'));
});

it('gives one code per company and page, the same every time, opaque and without the company', function (): void {
    workIn($this->tenant);

    expect(PortalCode::for('portal.vacations.show'))->toBe($this->code)
        ->and(PortalCode::for('portal.policy.show'))->not->toBe($this->code)
        ->and($this->code)->toMatch('/\A[A-Za-z0-9]{24}\z/')
        ->and($this->code)->not->toContain('acme');

    workIn(Tenant::factory()->create());
    expect(PortalCode::for('portal.vacations.show'))->not->toBe($this->code);
});

it('only names pages of the person', function (string $routeName): void {
    workIn($this->tenant);
    PortalCode::for($routeName);
})->with(['dashboard', 'login', 'worker.link.show', 'portal.nope', 'worker.leave'])->throws(InvalidArgumentException::class);

it('names a page with an optional part, like the week of attendance', function (): void {
    workIn($this->tenant);

    $this->get(route('worker.notice.short', PortalCode::for('attendance.device.week.show')))->assertRedirect(route('attendance.device.week.show', 'acme'));
});

it('redirects the code of a company\'s candidates to its status page, where they ask for a new link by mail (H21)', function (): void {
    workIn($this->tenant);
    $code = App\Modules\Recruitment\Models\CareersStatusCode::for();
    workIn(Tenant::factory()->create(['slug' => 'tercera']));

    $this->get(route('worker.notice.short', $code))->assertRedirect(route('careers.status.show', 'acme'));
});

it('answers an unknown code with a plain not found, which says nothing about anyone', function (): void {
    $this->get(route('worker.notice.short', 'not-a-code'))->assertNotFound();
});

it('throttles the codes per address', function (): void {
    foreach (range(1, 300) as $_) {
        $this->get(route('worker.notice.short', 'not-a-code'))->assertNotFound();
    }

    $this->get(route('worker.notice.short', $this->code))->assertTooManyRequests();
});
