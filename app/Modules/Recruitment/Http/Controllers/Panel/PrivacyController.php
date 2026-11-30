<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\AnswerDataRequest;
use App\Modules\Recruitment\Actions\CancelCandidateData;
use App\Modules\Recruitment\Actions\ExportCandidateData;
use App\Modules\Recruitment\Actions\RecordDataRequestDelivery;
use App\Modules\Recruitment\Actions\RectifyCandidateData;
use App\Modules\Recruitment\Actions\ResendDataRequestAnswer;
use App\Modules\Recruitment\Http\Requests\AnswerDataRequestRequest;
use App\Modules\Recruitment\Http\Requests\CancelCandidateDataRequest;
use App\Modules\Recruitment\Http\Requests\DataRequestDeliveryRequest;
use App\Modules\Recruitment\Http\Requests\RectifyCandidateDataRequest;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Support\PrivacyPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Privacidad» (design §6.9): the ARCO requests of the candidates, their answer and the copy of a candidate's data, for
 * whoever attends the privacy of candidates. A candidate or request of another company is a 404.
 */
final readonly class PrivacyController
{
    public const int CANDIDATES = 20;

    public function index(Request $request, PrivacyPage $page): Response
    {
        Gate::authorize('manage-candidate-privacy');

        return Inertia::render('recruitment/privacy', $page->show($request->string('tab')->toString(), $request->string('q')->trim()->limit(100, '')->toString()));
    }

    /** A copy of the candidate's data; of someone blocked, only while a request of theirs is owed (R28), to deliver it by other means. */
    public function export(Request $request, mixed $tenant, string $candidate, ExportCandidateData $export): StreamedResponse
    {
        Gate::authorize('manage-candidate-privacy');
        $model = Candidate::query()->where(fn (Builder $visible) => $visible->whereNull('blocked_at')
            ->orWhereIn('id', DataRequest::owed()->select('candidate_id')))->findOrFail($candidate);

        return $export->handle($model, $request->user()->id ?? abort(403));
    }

    public function answer(AnswerDataRequestRequest $request, AnswerDataRequest $answer): RedirectResponse
    {
        $answered = $answer->handle($request->dataRequest(), $request->userId());
        Inertia::flash('toast', $answered
            ? ['type' => 'success', 'message' => 'Registramos la respuesta y le escribimos a la persona.']
            : ['type' => 'info', 'message' => 'Esta solicitud ya estaba atendida.']);

        return back();
    }

    /** «Corregir datos» of a rectification: the name and the phone, and the request answered. */
    public function rectify(RectifyCandidateDataRequest $request, RectifyCandidateData $rectify): RedirectResponse
    {
        $rectify->handle($request->dataRequest(), $request->name(), $request->mobile(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Corregimos sus datos y le escribimos a la persona.']);

        return back();
    }

    /** «Cancelar sus datos» of an erasure or an opposition: answered, withdrawn and blocked until the retention erases them. */
    public function cancel(CancelCandidateDataRequest $request, CancelCandidateData $cancel): RedirectResponse
    {
        $cancel->handle($request->dataRequest(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cancelamos sus datos y le escribimos a la persona.']);

        return back();
    }

    /** «Reenviar respuesta»: a new link and the email again, to an answer that never left or whose link expired. */
    public function resend(AnswerDataRequestRequest $request, ResendDataRequestAnswer $resend): RedirectResponse
    {
        $resend->handle($request->dataRequest(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Le volvimos a escribir a la persona con un enlace nuevo.']);

        return back();
    }

    /** «Registrar entrega por otro medio»: the answer reached the person some other way; the request is fulfilled. */
    public function deliver(DataRequestDeliveryRequest $request, RecordDataRequestDelivery $record): RedirectResponse
    {
        $record->handle($request->dataRequest(), $request->note(), $request->deliveredOn(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Registramos la entrega. La solicitud quedó atendida.']);

        return back();
    }

    /**
     * The candidates to export «Exportar datos de un candidato», by name or email, a few at a time; never the blocked.
     *
     * @return list<array{value: string, label: string}>
     */
    public function candidates(Request $request): array
    {
        Gate::authorize('manage-candidate-privacy');

        return array_values(Candidate::query()->whereNull('blocked_at')->matching(['name', 'email'], $request->string('q')->trim()->limit(100, '')->toString())
            ->orderBy('name')->orderBy('id')->limit(self::CANDIDATES)->get(['id', 'name', 'email'])
            ->map(fn (Candidate $candidate): array => ['value' => $candidate->id, 'label' => $candidate->email === null ? $candidate->name : "{$candidate->name} · {$candidate->email}"])->all());
    }
}
