<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers;

use App\Modules\WorkerAccess\Contracts\WorkerSession;
use App\Modules\WorkerAccess\Http\Requests\UpdateNoticePreferencesRequest;
use App\Modules\WorkerAccess\Support\NoticePreferences;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** «Mis avisos» in the person's pages (NoticePreferences): what their company sends by WhatsApp and what they turned off. */
final readonly class NoticePreferencesController
{
    public function __construct(private WorkerSession $session, private NoticePreferences $preferences) {}

    public function show(string $tenant): Response
    {
        $identity = $this->session->current() ?? abort(404);
        $preferences = $this->preferences->of($identity);

        return Inertia::render('worker-access/notices', [
            'slug' => $tenant,
            'company' => $identity->companyName,
            'hasMobile' => $preferences['mobileEnding'] !== null,
            ...$preferences,
        ]);
    }

    public function update(UpdateNoticePreferencesRequest $request): RedirectResponse
    {
        $this->preferences->save($this->session->current() ?? abort(404), $request->muted());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos sus avisos.']);

        return back();
    }
}
