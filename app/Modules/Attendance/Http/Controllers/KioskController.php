<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\ActivateKioskByCode;
use App\Modules\Attendance\Actions\ActivateKioskDevice;
use App\Modules\Attendance\Actions\IssueKioskCode;
use App\Modules\Attendance\Actions\IssueKioskDevice;
use App\Modules\Attendance\Actions\ReissueKioskDevice;
use App\Modules\Attendance\Actions\RenameKioskDevice;
use App\Modules\Attendance\Actions\RevokeKioskDevice;
use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Exceptions\WorkCenterNotAvailable;
use App\Modules\Attendance\Http\Requests\KioskNameRequest;
use App\Modules\Attendance\Http\Requests\KioskRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Support\QrImage;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The QR screen of a work center: RH issues and revokes it in the panel; the screen (a fixed tablet, no account) shows the
 * center's rotating code. Its link opens once: the cookie (httpOnly) gets a new secret and the link dies; the secret is never in
 * the page or in an address.
 * A screen without a valid token, revoked, of another company or of an archived center gets the same 404.
 */
final class KioskController
{
    public const string COOKIE = PairedScreens::COOKIE;

    /** A screen stays on for years; RH ends it by revoking it, not by letting the cookie lapse. */
    private const int COOKIE_MINUTES = 60 * 24 * 365 * 5;

    public function __construct(private readonly Companies $companies, private readonly WorkCenters $workCenters, private readonly Timezones $timezones, private readonly IssueKioskCode $issueCode) {}

    public function store(KioskRequest $request, mixed $tenant, IssueKioskDevice $issue): RedirectResponse
    {
        try {
            $token = $issue->handle($request->string('work_center_id')->toString(), $request->string('name')->toString(), $request->boolean('may_punch'));
        } catch (WorkCenterNotAvailable) {
            abort(404);
        }

        $this->handOff($tenant, $token, $request->string('name')->trim()->toString());

        return back();
    }

    /** A new link for a screen never seen, shown once: the one before dies (a link preview may have opened it). */
    public function reissue(mixed $tenant, string $kiosk, ReissueKioskDevice $reissue): RedirectResponse
    {
        Gate::authorize('manage-attendance');
        $token = $reissue->handle($kiosk);

        if ($token === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Esa pantalla ya muestra el código o está revocada. Para cambiarla, revócala y emite otra.']);
        } else {
            $this->handOff($tenant, $token, KioskDevice::query()->findOrFail($kiosk)->name);
        }

        return back();
    }

    public function update(KioskNameRequest $request, mixed $tenant, string $kiosk, RenameKioskDevice $rename): RedirectResponse
    {
        $name = $request->string('name')->trim()->toString();
        $changed = $rename->handle($kiosk, $name, $request->has('may_punch') ? $request->boolean('may_punch') : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => self::edited($name, $changed)]);

        return back();
    }

    /**
     * What an edit of a screen changed, in words: its name, marking with a badge and a PIN, both, or nothing.
     *
     * @param  array{renamed: bool, mayPunch: bool|null}  $changed
     */
    private static function edited(string $name, array $changed): string
    {
        $said = array_filter([
            $changed['renamed'] ? 'Pantalla renombrada.' : null,
            match ($changed['mayPunch']) {
                true => "«{$name}» ya toma marcas con gafete y PIN.",
                false => "«{$name}» ya no toma marcas con gafete y PIN.",
                null => null,
            },
        ]);

        return $said === [] ? 'La pantalla ya estaba así.' : implode(' ', $said);
    }

    public function destroy(mixed $tenant, string $kiosk, RevokeKioskDevice $revoke): RedirectResponse
    {
        Gate::authorize('manage-attendance');
        $revoke->handle($kiosk);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pantalla revocada. Ya no muestra el código.']);

        return back();
    }

    public function activate(string $tenant, string $token, ActivateKioskDevice $activate): RedirectResponse
    {
        $secret = $activate->handle($token);
        abort_if($secret === null, 404);

        return $this->opened($tenant, $secret);
    }

    /** Where a tablet without a camera types the code of its new screen. Nothing of any screen until a code opens one. */
    public function code(string $tenant): Response
    {
        return Inertia::render('attendance/kiosk-code', [
            'slug' => $tenant,
            'company' => $this->companies->current()->tradeName,
            'codeMinutes' => config()->integer('attendance.kiosk_code.minutes'),
        ]);
    }

    /** The code typed: the screen opens as with its link; anything that fails gets the same answer. */
    public function redeem(Request $request, string $tenant, ActivateKioskByCode $activate): RedirectResponse
    {
        $typed = $request->input('activation_code');
        // The tablet may type it as it is shown, «482 913».
        $secret = $activate->handle(is_string($typed) ? Str::of($typed)->replace(' ', '')->limit(12, '')->toString() : '');

        if ($secret === null) {
            return back()->withErrors(['activation_code' => 'Ese código no abrió la pantalla. Revise los seis números o pida uno nuevo a Recursos Humanos.']);
        }

        return $this->opened($tenant, $secret);
    }

    public function show(Request $request, string $tenant): Response
    {
        [$kiosk, $center] = $this->screen($request->cookie(self::COOKIE));
        $timezone = $this->timezones->forCenter($center->id);

        return Inertia::render('attendance/kiosk', [
            'company' => $this->companies->current()->tradeName,
            'center' => $center->name,
            'screen' => $kiosk->name,
            // Whether RH allowed it to take marks with a badge and a PIN (criterio 4.2): the page offers it, or not.
            'mayPunch' => $kiosk->may_punch,
            // The company's address segment: where the steps with the badge go (`a/{slug}/kiosk/…`).
            'slug' => $tenant,
            'qrUrl' => route('attendance.device.kiosk.qr', $tenant),
            'qrSeconds' => config()->integer('attendance.qr.window_seconds'),
            // The clock on the screen is the center's, whatever the tablet's zone.
            'timezone' => $timezone,
            'timezoneLabel' => $this->timezones->label($timezone),
            // The server's time, in milliseconds: the clock never comes from the tablet.
            'now' => CarbonImmutable::now()->getTimestampMs(),
        ]);
    }

    public function qr(Request $request, string $tenant): JsonResponse
    {
        [$kiosk] = $this->screen($request->cookie(self::COOKIE));
        $now = CarbonImmutable::now();

        if ($kiosk->last_seen_at === null || $kiosk->last_seen_at->addMinute()->lessThanOrEqualTo($now)) {
            $kiosk->update(['last_seen_at' => $now]);
        }

        // `{window}.{hmac}`: the window travels with the code, so a phone that reads it without a connection can be believed
        // about when the window began (criterio 3.3.1).
        $token = QrToken::issue($kiosk->tenant_id, $kiosk->work_center_id, $now);
        // The page of Marcar (a GET) reads the code from the address: a phone camera opens it.
        $url = url("me/{$tenant}/punch").'?'.http_build_query(['q' => $token]);
        $expiresAt = QrToken::expiresAt($now);

        return response()->json([
            'token' => $token,
            'url' => $url,
            'qr' => QrImage::dataUri($url),
            'expiresAt' => $expiresAt->toIso8601String(),
            // Seconds, so the screen's own clock does not matter.
            'expiresIn' => $expiresAt->getTimestamp() - $now->getTimestamp(),
            // The server's time again with each code, so a screen on for months keeps to it.
            'now' => $now->getTimestampMs(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Shows a just issued screen's way to the tablet, once: its link (and the link's QR, for the tablet's camera), and the code
     * to type where there is no camera, with where to type it.
     */
    private function handOff(mixed $tenant, string $token, string $name): void
    {
        $link = route('attendance.device.kiosk.activate', [$tenant, $token]);

        Inertia::flash('kioskLink', $link);
        Inertia::flash('kioskHandoff', [
            'name' => $name,
            'qr' => QrImage::dataUri($link),
            'code' => $this->issueCode->handle($token),
            'codeUrl' => route('attendance.device.kiosk.code', $tenant),
            'codeMinutes' => config()->integer('attendance.kiosk_code.minutes'),
        ]);
    }

    /**
     * The screen just opened, by its link or its code: its secret to an httpOnly cookie of the company's device paths. Lax,
     * not Strict: the link is tapped in an email or a chat, a cross-site navigation whose redirect would go without a Strict
     * cookie. The cookie only lets the screen read its code.
     */
    private function opened(string $tenant, string $secret): RedirectResponse
    {
        return redirect()->route('attendance.device.kiosk.show', $tenant)
            ->withCookie(cookie(self::COOKIE, $secret, self::COOKIE_MINUTES, "/a/{$tenant}", httpOnly: true, sameSite: 'lax'));
    }

    /**
     * The screen of a token and its center in use; 404, the same for every cause, otherwise.
     *
     * @return array{KioskDevice, WorkCenterSummary}
     */
    private function screen(mixed $token): array
    {
        $kiosk = is_string($token) ? KioskDevice::findActive($token) : null;
        $center = $kiosk === null ? null : $this->workCenters->findActive($kiosk->work_center_id);

        abort_if($kiosk === null || $center === null, 404);

        return [$kiosk, $center];
    }
}
