<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalFrame;
use App\Modules\WorkerAccess\Contracts\WorkerDays;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The person's entrance, `me/{slug}`: with a session, their start (Marcar, where the company keeps the registro de jornada: the bar's
 * Inicio); without one, the screen to enter, which names nobody (whoever entered on this device before leaves no trace on it), even
 * on a phone that remembers the person.
 */
final readonly class HomeController
{
    public function __construct(private Companies $companies, private WorkerSessionStore $sessions) {}

    public function __invoke(string $tenant, PortalFrame $frame, WorkerDays $days): Response|RedirectResponse
    {
        $session = $this->sessions->open();

        if ($session === null) {
            return Inertia::render('worker-access/enter', [
                'company' => $this->companies->current()->tradeName,
                'optionsUrl' => route('worker.enter.options', $tenant),
                'enterUrl' => route('worker.enter', $tenant),
                'linkUrl' => route('worker.link.request', $tenant),
            ]);
        }

        $links = $frame->links();

        // Inicio is Marcar where the company keeps the registro de jornada (Mi semana is there only then).
        if ($links->weekUrl !== null) {
            return redirect()->to($links->homeUrl);
        }

        $day = $days->of($session->identity);

        return Inertia::render('worker-access/home', [
            'company' => $session->identity->companyName,
            'name' => $session->identity->personName,
            'slug' => $tenant,
            // The bar, and the person's tools with what waits in them.
            'frame' => $frame->for($session->identity),
            // Their own day (marks and what comes next), where the company keeps one: the start opens on the moment they are in.
            'day' => $day === null ? null : ['center' => $day->center, 'marks' => array_map(fn (array $mark): array => ['type' => $mark['type'], 'time' => $mark['time'], 'at' => $mark['at']], $day->marks), 'next' => $day->next],
            // The server's clock, in milliseconds: the hours of the day count with it, not with the phone's.
            'now' => CarbonImmutable::now()->getTimestampMs(),
        ]);
    }
}
