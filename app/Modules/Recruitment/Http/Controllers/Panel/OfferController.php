<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Actions\RecordAudit;
use App\Modules\Recruitment\Actions\ApproveOffer;
use App\Modules\Recruitment\Actions\DraftOffer;
use App\Modules\Recruitment\Actions\RecordOfferAnswer;
use App\Modules\Recruitment\Actions\ReviseOffer;
use App\Modules\Recruitment\Actions\SendOffer;
use App\Modules\Recruitment\Actions\SubmitOfferForApproval;
use App\Modules\Recruitment\Actions\WithdrawOffer;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Http\Requests\OfferActionRequest;
use App\Modules\Recruitment\Http\Requests\OfferRequest;
use App\Modules\Recruitment\Http\Requests\RecordOfferAnswerRequest;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Support\OffersPage;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The offers of the company (board Ofertas): written by whoever manages vacancies and approved, when they need it, by whoever
 * may approve offers. Saving the terms leaves the offer ready to send, or waiting for approval. An offer of another company
 * is a 404.
 */
final readonly class OfferController
{
    public function index(Request $request, OffersPage $page): Response
    {
        Gate::authorize('view-recruitment');
        // The names and the pay of the candidates: for whoever makes offers or approves them; the rest sees how many there are.
        $sees = Gate::any(['manage-vacancies', 'approve-offers']);

        return Inertia::render('recruitment/offers', [
            ...$page->show($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString(), $request->string('offer')->toString(), $sees),
            'seesOffers' => $sees,
            'today' => now(config()->string('app.display_timezone'))->toDateString(),
            'canManage' => Gate::allows('manage-vacancies'),
            'canApprove' => Gate::allows('approve-offers'),
        ]);
    }

    /** «Hacer oferta» on an application. */
    public function store(OfferRequest $request, mixed $tenant, string $application, DraftOffer $draft, SubmitOfferForApproval $submit): RedirectResponse
    {
        $offer = $draft->handle($request->application(), $request->terms(), $request->userId());

        return $this->submitted($tenant, $offer, $submit->handle($offer, $request->userId()));
    }

    /** «Hacer una versión nueva». */
    public function revise(OfferRequest $request, mixed $tenant, string $offer, ReviseOffer $revise, SubmitOfferForApproval $submit): RedirectResponse
    {
        $next = $revise->handle($request->offer(), $request->terms(), $request->userId());

        return $this->submitted($tenant, $next, $submit->handle($next, $request->userId()));
    }

    public function approve(OfferActionRequest $request, mixed $tenant, string $offer, ApproveOffer $approve): RedirectResponse
    {
        $approve->handle($request->offer(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Oferta aprobada. Ya se puede enviar.']);

        return back();
    }

    public function send(OfferActionRequest $request, mixed $tenant, string $offer, SendOffer $send): RedirectResponse
    {
        $send->handle($request->offer(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Oferta enviada. La persona la responde desde su enlace.']);

        return back();
    }

    public function withdraw(OfferActionRequest $request, mixed $tenant, string $offer, WithdrawOffer $withdraw): RedirectResponse
    {
        $withdraw->handle($request->offer(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Oferta retirada.']);

        return back();
    }

    /** «Registrar aceptación a mano», with the signed letter if there is one. */
    public function answer(RecordOfferAnswerRequest $request, mixed $tenant, string $offer, RecordOfferAnswer $record): RedirectResponse
    {
        $answer = $request->answer();
        $record->handle($request->offer(), $answer, $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => $answer->accept ? 'Registramos que aceptó la oferta.' : 'Registramos que declinó la oferta.']);

        return back();
    }

    /** The signed letter of an offer, always as a download; each one goes to the audit trail. */
    public function letter(mixed $tenant, string $offer, RecruitmentFiles $files, RecordAudit $audit): StreamedResponse
    {
        Gate::authorize('manage-vacancies');
        $file = CandidateFile::query()->where('kind', 'offer_letter')->findOrFail(Offer::query()->findOrFail($offer)->signed_letter_file_id);
        $audit->handle('recruitment.offer_letter_downloaded', $file, ['kind' => 'offer_letter']);

        return $files->stream($file->path, $file->original_name);
    }

    private function submitted(mixed $tenant, Offer $offer, OfferStatus $status): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $status === OfferStatus::PendingApproval
            ? 'Oferta guardada. Espera la aprobación de alguien con «Aprobar ofertas».'
            : 'Oferta lista para enviar.']);

        return to_route('tenant.recruitment.offers.index', ['tenant' => $tenant, 'tab' => 'all', 'offer' => $offer->id]);
    }
}
