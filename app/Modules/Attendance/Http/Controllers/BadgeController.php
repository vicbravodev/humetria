<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\ClearBadgePin;
use App\Modules\Attendance\Actions\IssueBadge;
use App\Modules\Attendance\Actions\RevokeBadge;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Requests\BadgeRequest;
use App\Modules\Attendance\Support\QrImage;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use Closure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use InvalidArgumentException;

/**
 * The badge of a person without a phone (criterio 5.5). Issuing flashes its code once, as `badge` ({code, name}) with its QR as
 * `badgeQr`, to be printed, without a notice beside its dialog: it is never shown again. A person of another company is a 404.
 */
final readonly class BadgeController
{
    public function __construct(private Roster $roster) {}

    public function issue(BadgeRequest $request, IssueBadge $issue, mixed $tenant, string $employee): RedirectResponse
    {
        $person = $this->person($employee);

        return $this->guarded(function () use ($request, $issue, $person): RedirectResponse {
            try {
                $issued = $issue->handle($person->id, ($request->user() ?? abort(401))->id);
            } catch (InvalidArgumentException) {
                return $this->toast('error', IssueBadge::GONE);
            }

            Inertia::flash('badge', ['code' => $issued->code, 'name' => $person->name]);
            // The QR of the plain code, for the printed badge: the tablet's camera reads it (KioskBadgeController normalizes it).
            Inertia::flash('badgeQr', QrImage::dataUri($issued->code));

            // No notice: the dialog that shows the badge says it, and a notice would cover its title on a phone.
            return back();
        });
    }

    public function revoke(BadgeRequest $request, RevokeBadge $revoke, mixed $tenant, string $employee): RedirectResponse
    {
        $person = $this->person($employee);

        return $this->guarded(fn (): RedirectResponse => $revoke->handle($person->id, ($request->user() ?? abort(401))->id) === null
            ? $this->toast('error', "{$person->name} no tiene gafete.")
            : $this->toast('success', "El gafete de {$person->name} ya no sirve."));
    }

    public function clearPin(BadgeRequest $request, ClearBadgePin $clear, mixed $tenant, string $employee): RedirectResponse
    {
        $person = $this->person($employee);

        return $this->guarded(fn (): RedirectResponse => $clear->handle($person->id, ($request->user() ?? abort(401))->id) === null
            ? $this->toast('error', "{$person->name} no tiene gafete.")
            : $this->toast('success', "{$person->name} elige un PIN nuevo la próxima vez que use su gafete."));
    }

    private function person(string $employee): RosterEntry
    {
        return $this->roster->find($employee) ?? abort(404);
    }

    /** @param  Closure(): RedirectResponse  $decide */
    private function guarded(Closure $decide): RedirectResponse
    {
        try {
            return $decide();
        } catch (OwnRecordRefused) {
            return $this->toast('error', OwnRecordRefused::MESSAGE);
        }
    }

    private function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
