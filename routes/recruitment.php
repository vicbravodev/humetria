<?php

declare(strict_types=1);

// Required from routes/company.php, inside the company group: these routes live under /admin/{tenant}/recruitment.
// Every name starts with tenant.recruitment.

use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Http\Controllers\Panel\AiController;
use App\Modules\Recruitment\Http\Controllers\Panel\CandidateController;
use App\Modules\Recruitment\Http\Controllers\Panel\CareersPageController;
use App\Modules\Recruitment\Http\Controllers\Panel\EvidenceController;
use App\Modules\Recruitment\Http\Controllers\Panel\HireController;
use App\Modules\Recruitment\Http\Controllers\Panel\HiringManagerController;
use App\Modules\Recruitment\Http\Controllers\Panel\InterviewController;
use App\Modules\Recruitment\Http\Controllers\Panel\MetricsController;
use App\Modules\Recruitment\Http\Controllers\Panel\OfferController;
use App\Modules\Recruitment\Http\Controllers\Panel\OptionsController;
use App\Modules\Recruitment\Http\Controllers\Panel\PipelineController;
use App\Modules\Recruitment\Http\Controllers\Panel\PrivacyController;
use App\Modules\Recruitment\Http\Controllers\Panel\RequisitionController;
use App\Modules\Recruitment\Http\Controllers\Panel\SettingsController;
use App\Modules\Recruitment\Http\Controllers\Panel\VacancyController;
use Illuminate\Support\Facades\Route;

/** @var string $notReserved */
// What the company adjusts: the settings, the catalogs, the emails and the pipeline. Whoever sees recruitment reads it;
// whoever configures it writes.
Route::get('admin/{tenant:slug}/recruitment/settings', [SettingsController::class, 'show'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.show');
Route::patch('admin/{tenant:slug}/recruitment/settings', [SettingsController::class, 'update'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.update');
Route::put('admin/{tenant:slug}/recruitment/settings/emails/{type}', [SettingsController::class, 'updateEmail'])->where('tenant', $notReserved)->whereIn('type', array_column(EmailTemplate::cases(), 'value'))->name('tenant.recruitment.settings.emails.update');
Route::post('admin/{tenant:slug}/recruitment/settings/catalogs/{catalog}', [SettingsController::class, 'storeEntry'])->where('tenant', $notReserved)->whereIn('catalog', array_column(Catalog::cases(), 'value'))->name('tenant.recruitment.settings.catalogs.store');
Route::put('admin/{tenant:slug}/recruitment/settings/catalogs/{catalog}/{entry}', [SettingsController::class, 'updateEntry'])->where('tenant', $notReserved)->whereIn('catalog', array_column(Catalog::cases(), 'value'))->whereUuid('entry')->name('tenant.recruitment.settings.catalogs.update');
Route::post('admin/{tenant:slug}/recruitment/settings/catalogs/{catalog}/{entry}/archive', [SettingsController::class, 'archiveEntry'])->where('tenant', $notReserved)->whereIn('catalog', array_column(Catalog::cases(), 'value'))->whereUuid('entry')->name('tenant.recruitment.settings.catalogs.archive');
Route::put('admin/{tenant:slug}/recruitment/settings/pipelines/{template}', [SettingsController::class, 'updatePipeline'])->where('tenant', $notReserved)->whereUuid('template')->name('tenant.recruitment.settings.pipelines.update');

// «Jefes que contratan», a tab of the settings: who answers for hiring from their portal (design §6.4).
Route::get('admin/{tenant:slug}/recruitment/settings/hiring-managers/employees', [HiringManagerController::class, 'employees'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.hiring-managers.employees');
Route::post('admin/{tenant:slug}/recruitment/settings/hiring-managers', [HiringManagerController::class, 'store'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.hiring-managers.store');
Route::delete('admin/{tenant:slug}/recruitment/settings/hiring-managers/{employee}', [HiringManagerController::class, 'destroy'])->where('tenant', $notReserved)->whereUuid('employee')->name('tenant.recruitment.settings.hiring-managers.destroy');

// The content of the public careers page, a tab of the settings: its sections, its cover, its team photos and its centers.
// A file goes by POST: PHP does not read the body of a multipart PUT.
Route::put('admin/{tenant:slug}/recruitment/settings/careers', [CareersPageController::class, 'update'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.careers.update');
Route::post('admin/{tenant:slug}/recruitment/settings/careers/cover', [CareersPageController::class, 'storeCover'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.careers.cover.store');
Route::delete('admin/{tenant:slug}/recruitment/settings/careers/cover', [CareersPageController::class, 'destroyCover'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.careers.cover.destroy');
Route::post('admin/{tenant:slug}/recruitment/settings/careers/photos', [CareersPageController::class, 'storePhoto'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.careers.photos.store');
Route::delete('admin/{tenant:slug}/recruitment/settings/careers/photos/{photo}', [CareersPageController::class, 'destroyPhoto'])->where('tenant', $notReserved)->whereUuid('photo')->name('tenant.recruitment.settings.careers.photos.destroy');
Route::post('admin/{tenant:slug}/recruitment/settings/careers/locations', [CareersPageController::class, 'storeLocation'])->where('tenant', $notReserved)->name('tenant.recruitment.settings.careers.locations.store');
Route::delete('admin/{tenant:slug}/recruitment/settings/careers/locations/{location}', [CareersPageController::class, 'destroyLocation'])->where('tenant', $notReserved)->whereUuid('location')->name('tenant.recruitment.settings.careers.locations.destroy');

// The vacancies: the list for whoever sees recruitment; writing, publishing, pausing and closing for whoever manages them.
Route::get('admin/{tenant:slug}/recruitment/vacancies', [VacancyController::class, 'index'])->where('tenant', $notReserved)->name('tenant.recruitment.vacancies.index');
Route::get('admin/{tenant:slug}/recruitment/vacancies/create', [VacancyController::class, 'create'])->where('tenant', $notReserved)->name('tenant.recruitment.vacancies.create');
Route::post('admin/{tenant:slug}/recruitment/vacancies', [VacancyController::class, 'store'])->where('tenant', $notReserved)->name('tenant.recruitment.vacancies.store');
// «Copiar anuncio»: the ad of one vacancy as plain text, asked for when the menu is used (never with the list).
Route::get('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/ad', [VacancyController::class, 'ad'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.ad');
Route::get('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/edit', [VacancyController::class, 'edit'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.edit');
Route::put('admin/{tenant:slug}/recruitment/vacancies/{vacancy}', [VacancyController::class, 'update'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.update');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/open', [VacancyController::class, 'open'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.open');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/pause', [VacancyController::class, 'pause'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.pause');
// The kit of an interview stage of the vacancy, saved apart from the rest: its questions point at saved criteria.
Route::put('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/kits/{stage}', [VacancyController::class, 'kit'])->where('tenant', $notReserved)->whereUuid('vacancy')->whereUuid('stage')->name('tenant.recruitment.vacancies.kits.update');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/close', [VacancyController::class, 'close'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.close');

// The AI of support (design §6.7), each a button HR presses, throttled per person: on a saved vacancy for whoever manages
// vacancies, on an application for whoever reviews candidates. It never moves a stage nor decides an application.
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/ai/analysis', [AiController::class, 'analyze'])->where('tenant', $notReserved)->whereUuid('vacancy')->middleware('throttle:recruitment-ai')->name('tenant.recruitment.vacancies.ai.analysis');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/ai/ad', [AiController::class, 'ad'])->where('tenant', $notReserved)->whereUuid('vacancy')->middleware('throttle:recruitment-ai')->name('tenant.recruitment.vacancies.ai.ad');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/ai/questions', [AiController::class, 'questions'])->where('tenant', $notReserved)->whereUuid('vacancy')->middleware('throttle:recruitment-ai')->name('tenant.recruitment.vacancies.ai.questions');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/ai/opportunities', [AiController::class, 'opportunities'])->where('tenant', $notReserved)->whereUuid('vacancy')->middleware('throttle:recruitment-ai')->name('tenant.recruitment.vacancies.ai.opportunities');
Route::post('admin/{tenant:slug}/recruitment/applications/{application}/ai-assessment', [AiController::class, 'assess'])->where('tenant', $notReserved)->whereUuid('application')->middleware('throttle:recruitment-ai')->name('tenant.recruitment.applications.assess');

// The process of a vacancy: its board for whoever sees recruitment; moving, rejecting and adding candidates for whoever
// reviews them.
Route::get('admin/{tenant:slug}/recruitment/vacancies/{vacancy}', [PipelineController::class, 'show'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.vacancies.show');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/applications', [PipelineController::class, 'store'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.applications.store');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/applications/move', [PipelineController::class, 'move'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.applications.move');
Route::post('admin/{tenant:slug}/recruitment/vacancies/{vacancy}/applications/reject', [PipelineController::class, 'reject'])->where('tenant', $notReserved)->whereUuid('vacancy')->name('tenant.recruitment.applications.reject');

// The interviews of an application, for whoever reviews candidates: scheduling one, moving it and cancelling it, each time with its
// invitation (.ics) to the candidate and to each interviewer; and the scorecard of whoever interviewed.
Route::post('admin/{tenant:slug}/recruitment/applications/{application}/interviews', [InterviewController::class, 'store'])->where('tenant', $notReserved)->whereUuid('application')->name('tenant.recruitment.applications.interviews.store');
Route::put('admin/{tenant:slug}/recruitment/interviews/{interview}', [InterviewController::class, 'update'])->where('tenant', $notReserved)->whereUuid('interview')->name('tenant.recruitment.applications.interviews.update');
Route::post('admin/{tenant:slug}/recruitment/interviews/{interview}/cancel', [InterviewController::class, 'cancel'])->where('tenant', $notReserved)->whereUuid('interview')->name('tenant.recruitment.applications.interviews.cancel');
// The scorecard of a member of the panel who interviewed: sent once, fixed after.
Route::post('admin/{tenant:slug}/recruitment/interviews/{interview}/scorecard', [InterviewController::class, 'scorecard'])->where('tenant', $notReserved)->whereUuid('interview')->name('tenant.recruitment.applications.scorecards.store');

// The page of a candidate, for whoever reviews candidates: who they are, their files, each application with its history,
// and the mark of an employee of the company who applies. A blocked candidate is a 404.
Route::get('admin/{tenant:slug}/recruitment/candidates/employees', [CandidateController::class, 'employees'])->where('tenant', $notReserved)->name('tenant.recruitment.candidates.employees');
Route::get('admin/{tenant:slug}/recruitment/candidates/{candidate}', [CandidateController::class, 'show'])->where('tenant', $notReserved)->whereUuid('candidate')->name('tenant.recruitment.candidates.show');
Route::get('admin/{tenant:slug}/recruitment/candidates/{candidate}/files/{file}', [CandidateController::class, 'file'])->where('tenant', $notReserved)->whereUuid('candidate')->whereUuid('file')->name('tenant.recruitment.candidates.files.show');
Route::post('admin/{tenant:slug}/recruitment/candidates/{candidate}/internal', [CandidateController::class, 'internal'])->where('tenant', $notReserved)->whereUuid('candidate')->name('tenant.recruitment.candidates.internal');
Route::post('admin/{tenant:slug}/recruitment/candidates/{candidate}/merge', [CandidateController::class, 'merge'])->where('tenant', $notReserved)->whereUuid('candidate')->name('tenant.recruitment.candidates.merge');

// The requisitions the managers ask for: the queue for whoever sees recruitment; the answer, or a change asked of the
// manager, for whoever approves them.
Route::get('admin/{tenant:slug}/recruitment/requisitions', [RequisitionController::class, 'index'])->where('tenant', $notReserved)->name('tenant.recruitment.requisitions.index');
Route::post('admin/{tenant:slug}/recruitment/requisitions/{requisition}/decision', [RequisitionController::class, 'decide'])->where('tenant', $notReserved)->whereUuid('requisition')->name('tenant.recruitment.requisitions.decide');
Route::post('admin/{tenant:slug}/recruitment/requisitions/{requisition}/changes', [RequisitionController::class, 'changes'])->where('tenant', $notReserved)->whereUuid('requisition')->name('tenant.recruitment.requisitions.changes');

// The metrics of hiring (design §6.8): counts of processes, for whoever sees recruitment.
Route::get('admin/{tenant:slug}/recruitment/metrics', MetricsController::class)->where('tenant', $notReserved)->name('tenant.recruitment.metrics');
// The evidence of the NMX-R-025 for a period of the metrics (design §6.10), for whoever manages vacancies.
Route::get('admin/{tenant:slug}/recruitment/evidence', EvidenceController::class)->where('tenant', $notReserved)->name('tenant.recruitment.evidence');

// «Privacidad» (design §6.9): the ARCO requests of the candidates and the copy of their data, for whoever attends the
// privacy of candidates (tenant.recruitment.privacy.*).
Route::get('admin/{tenant:slug}/recruitment/privacy', [PrivacyController::class, 'index'])->where('tenant', $notReserved)->name('tenant.recruitment.privacy.index');
Route::get('admin/{tenant:slug}/recruitment/privacy/candidates', [PrivacyController::class, 'candidates'])->where('tenant', $notReserved)->name('tenant.recruitment.privacy.candidates');
Route::get('admin/{tenant:slug}/recruitment/privacy/candidates/{candidate}/export', [PrivacyController::class, 'export'])->where('tenant', $notReserved)->whereUuid('candidate')->name('tenant.recruitment.privacy.export');
Route::post('admin/{tenant:slug}/recruitment/privacy/requests/{request}/answer', [PrivacyController::class, 'answer'])->where('tenant', $notReserved)->whereUuid('request')->name('tenant.recruitment.privacy.answer');
Route::post('admin/{tenant:slug}/recruitment/privacy/requests/{request}/resend', [PrivacyController::class, 'resend'])->where('tenant', $notReserved)->whereUuid('request')->name('tenant.recruitment.privacy.resend');
Route::post('admin/{tenant:slug}/recruitment/privacy/requests/{request}/rectify', [PrivacyController::class, 'rectify'])->where('tenant', $notReserved)->whereUuid('request')->name('tenant.recruitment.privacy.rectify');
Route::post('admin/{tenant:slug}/recruitment/privacy/requests/{request}/cancel', [PrivacyController::class, 'cancel'])->where('tenant', $notReserved)->whereUuid('request')->name('tenant.recruitment.privacy.cancel');
Route::post('admin/{tenant:slug}/recruitment/privacy/requests/{request}/delivery', [PrivacyController::class, 'deliver'])->where('tenant', $notReserved)->whereUuid('request')->name('tenant.recruitment.privacy.deliver');

// The offers (design §6.3, §6.6): the list for whoever makes or approves them; writing, sending, withdrawing and recording
// the answer by hand for whoever manages vacancies; approving one for whoever may approve offers. Each version replaces the
// one before. A file goes by POST: PHP does not read the body of a multipart PUT.
Route::get('admin/{tenant:slug}/recruitment/offers', [OfferController::class, 'index'])->where('tenant', $notReserved)->name('tenant.recruitment.offers.index');
Route::post('admin/{tenant:slug}/recruitment/applications/{application}/offers', [OfferController::class, 'store'])->where('tenant', $notReserved)->whereUuid('application')->name('tenant.recruitment.offers.store');
Route::post('admin/{tenant:slug}/recruitment/offers/{offer}/versions', [OfferController::class, 'revise'])->where('tenant', $notReserved)->whereUuid('offer')->name('tenant.recruitment.offers.revise');
Route::post('admin/{tenant:slug}/recruitment/offers/{offer}/approve', [OfferController::class, 'approve'])->where('tenant', $notReserved)->whereUuid('offer')->name('tenant.recruitment.offers.approve');
Route::post('admin/{tenant:slug}/recruitment/offers/{offer}/send', [OfferController::class, 'send'])->where('tenant', $notReserved)->whereUuid('offer')->name('tenant.recruitment.offers.send');
Route::post('admin/{tenant:slug}/recruitment/offers/{offer}/withdraw', [OfferController::class, 'withdraw'])->where('tenant', $notReserved)->whereUuid('offer')->name('tenant.recruitment.offers.withdraw');
Route::post('admin/{tenant:slug}/recruitment/offers/{offer}/answer', [OfferController::class, 'answer'])->where('tenant', $notReserved)->whereUuid('offer')->name('tenant.recruitment.offers.answer');
Route::get('admin/{tenant:slug}/recruitment/offers/{offer}/letter', [OfferController::class, 'letter'])->where('tenant', $notReserved)->whereUuid('offer')->name('tenant.recruitment.offers.letter');

// «Contratar» (design §6.2): an application with its accepted offer becomes a person of the company, for whoever manages
// vacancies, as making the offer is.
Route::post('admin/{tenant:slug}/recruitment/applications/{application}/hire', [HireController::class, 'store'])->where('tenant', $notReserved)->whereUuid('application')->name('tenant.recruitment.hires.store');

// The option lists of the fields of a vacancy, from the contracts of the organization (whoever recruits may not see its pages).
Route::get('admin/{tenant:slug}/recruitment/options/centers', [OptionsController::class, 'centers'])->where('tenant', $notReserved)->name('tenant.recruitment.options.centers');
Route::get('admin/{tenant:slug}/recruitment/options/grades', [OptionsController::class, 'grades'])->where('tenant', $notReserved)->name('tenant.recruitment.options.grades');
Route::get('admin/{tenant:slug}/recruitment/options/areas', [OptionsController::class, 'areas'])->where('tenant', $notReserved)->name('tenant.recruitment.options.areas');
