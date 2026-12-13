<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Messaging\Contracts\WorkerInviteChannel;
use App\Modules\Organization\Actions\SubmitSignupRequest;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Http\Middleware\GuardSignup;
use App\Modules\Organization\Http\Middleware\HandleSignupRequests;
use App\Modules\Organization\Http\Requests\SignupFormRequest;
use App\Modules\Organization\Support\PublicSignupLinks;
use App\Modules\Organization\Support\SignupNotice;
use App\Modules\Organization\Support\SignupTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page where a person of a work center asks to be registered: no account, no session, no cookie. The token in the
 * address is the credential of the link; nothing is read from the request but that (not the address nor the browser).
 */
final class SignupFormController extends Controller
{
    public function show(Request $request, string $token, PublicSignupLinks $links, WorkerInviteChannel $invites, SignupTicket $tickets): Response
    {
        $opened = $links->open($token);

        if ($opened === null) {
            return Inertia::render('organization-signup/unavailable', ['reason' => 'unknown', 'company' => null])->toResponse($request)->setStatusCode(404);
        }

        $request->attributes->set(HandleSignupRequests::OPENED, true);

        if ($opened->state() !== 'open') {
            return Inertia::render('organization-signup/unavailable', ['reason' => $opened->state(), 'company' => $opened->company])->toResponse($request);
        }

        return Inertia::render('organization-signup/form', [
            'company' => $opened->company,
            'center' => $opened->center,
            'area' => $opened->area,
            'token' => $token,
            'asksKeyword' => $opened->link->keyword !== null,
            'emailRequired' => ! $invites->byWhatsApp($opened->link->tenant_id),
            'genders' => array_map(fn (Gender $gender): array => ['value' => $gender->value, 'label' => $gender->label()], Gender::cases()),
            'notice' => SignupNotice::text($opened->company, $opened->legalName, $opened->address),
            'noticeVersion' => SignupNotice::VERSION,
            'ticket' => $tickets->issue($opened->link->id),
        ])->toResponse($request);
    }

    public function store(SignupFormRequest $request, SubmitSignupRequest $submit): JsonResponse
    {
        $submit->handle($request->opened()->link, $request->signup());

        return new JsonResponse(GuardSignup::RECEIVED, 201);
    }
}
