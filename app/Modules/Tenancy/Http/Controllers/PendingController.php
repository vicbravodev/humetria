<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\Http\Requests\PendingIndexRequest;
use App\Modules\Tenancy\Support\PendingInbox;
use App\Modules\Tenancy\Support\PendingRows;
use Inertia\Inertia;
use Inertia\Response;

/** Pendientes: what waits for the person in every tool, in one list (spec 2026-11-29-menu-por-area, «Bandeja de Pendientes»). */
final class PendingController extends Controller
{
    public function __invoke(PendingIndexRequest $request, PendingInbox $inbox, PendingRows $rows): Response
    {
        $user = $request->user();
        // The FormRequest refuses a guest: the check only narrows the type.
        abort_if($user === null, 403);

        return Inertia::render('tenancy/pending', [
            'items' => $rows->present($inbox->page($user, $request->tool(), $request->pageNumber())->withQueryString()),
            'counts' => $inbox->counts($user),
            'tool' => $request->tool(),
            // Its counts are already in hand: the menu's comes with the page instead of after it.
            'pending' => $inbox->menuCount($user),
        ]);
    }
}
