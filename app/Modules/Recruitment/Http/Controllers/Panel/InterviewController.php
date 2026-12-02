<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\CancelInterview;
use App\Modules\Recruitment\Actions\RescheduleInterview;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SubmitScorecard;
use App\Modules\Recruitment\Http\Requests\CancelInterviewRequest;
use App\Modules\Recruitment\Http\Requests\InterviewRequest;
use App\Modules\Recruitment\Http\Requests\ScorecardRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * The interviews of an application, for whoever reviews candidates: scheduling one, with its invitation to the candidate
 * and to each interviewer, moving it to another time or place, cancelling it, and the scorecard of a member who interviewed. One of
 * another company is a 404.
 */
final readonly class InterviewController
{
    public function store(InterviewRequest $request, ScheduleInterview $schedule): RedirectResponse
    {
        $schedule->handle($request->application(), $request->interviewData(), $request->user()->id ?? abort(403));

        return $this->done('Entrevista agendada. Enviamos la invitación a la persona candidata y a quienes entrevistan.');
    }

    public function update(InterviewRequest $request, RescheduleInterview $reschedule): RedirectResponse
    {
        $reschedule->handle($request->interview(), $request->slot(), $request->user()->id ?? abort(403));

        return $this->done('Entrevista reagendada. Enviamos la nueva invitación a todos.');
    }

    public function cancel(CancelInterviewRequest $request, CancelInterview $cancel): RedirectResponse
    {
        $cancel->handle($request->interview()->id, $request->user()->id ?? abort(403));

        return $this->done('Entrevista cancelada. Avisamos a la persona candidata y a quienes entrevistan.');
    }

    public function scorecard(ScorecardRequest $request, SubmitScorecard $submit): RedirectResponse
    {
        $submit->handle($request->interview(), $request->interviewerKey(), $request->scorecard());

        return $this->done('Evaluación enviada. Ya puedes ver las de los demás.');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
