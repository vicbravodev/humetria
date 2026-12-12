<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Support\QrImage;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The poster of a signup link (pantalla Cartel), on screen and as its printed sheet, to hang where the people of its center
 * see it. A poster, not a record: nothing audited. It never prints the keyword, which RH says in person. A closed link has
 * none, nor one whose center is no longer in use; a paused or expired one keeps it, and the screen says the QR takes nobody now.
 */
final readonly class SignupPosterController
{
    public function __construct(private WorkCenters $workCenters) {}

    public function show(mixed $tenant, string $link, Companies $companies): Response
    {
        $signupLink = $this->live($link);

        return Inertia::render('organization/signup-poster', [
            ...$this->poster($signupLink),
            'company' => $companies->current()->tradeName,
            'paused' => $signupLink->status === SignupLinkStatus::Paused,
            'expired' => $signupLink->expired(),
            'printUrl' => route('tenant.employees.signup-links.poster.print', ['tenant' => $tenant, 'link' => $signupLink->id]),
        ]);
    }

    public function print(mixed $tenant, string $link, CompanyBranding $branding): View
    {
        return view('organization.signup-poster-print', [...$this->poster($this->live($link)), 'brand' => $branding->current() ?? abort(404)]);
    }

    private function live(string $link): SignupLink
    {
        Gate::authorize('manage-organization');

        return SignupLink::query()->whereKey($link)->where('status', '!=', SignupLinkStatus::Closed)->firstOrFail();
    }

    /** @return array{center: string, url: string, shortUrl: string, qr: string} */
    private function poster(SignupLink $link): array
    {
        $url = $link->address();

        return [
            'center' => ($this->workCenters->findActive($link->work_center_id) ?? abort(404))->name,
            'url' => $url,
            'shortUrl' => (string) preg_replace('#^https?://#', '', $url),
            'qr' => QrImage::dataUri($url),
        ];
    }
}
