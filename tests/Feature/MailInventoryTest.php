<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\SurveyEmail;
use App\Modules\Campaigns\Notifications\ProgressDigest;
use App\Modules\Campaigns\Notifications\SurveyInvitation;
use App\Modules\Complaints\Notifications\ComplaintReceived;
use App\Modules\Complaints\Notifications\ComplaintsDigest;
use App\Modules\Complaints\Notifications\DailyCapReached;
use App\Modules\Complaints\Notifications\HandlersChanged;
use App\Modules\Complaints\Notifications\NewsOnYourCase;
use App\Modules\Complaints\Notifications\YouWereDesignated;
use App\Modules\Demos\Notifications\DemoRequested;
use App\Modules\Disclosure\Notifications\DisclosureDigest;
use App\Modules\Disclosure\Notifications\PolicyToConfirm;
use App\Modules\Interventions\Notifications\ProgramDigest;
use App\Modules\Organization\Notifications\SignupRequestsDigest;
use App\Modules\Results\Notifications\ClosingSummary;
use App\Modules\Results\Notifications\ReferralFollowUp;
use App\Modules\Results\Notifications\SupportWaiting;
use App\Modules\Seating\Notifications\RisksToConfirm;
use App\Modules\Seating\Notifications\SeatingDigest;
use App\Modules\Telework\Data\PortalPendingData;
use App\Modules\Telework\Notifications\AccidentReported;
use App\Modules\Telework\Notifications\DocumentsToConfirm;
use App\Modules\Telework\Notifications\NoticeAnswered;
use App\Modules\Telework\Notifications\PortalInvitation;
use App\Modules\Telework\Notifications\PortalReminder;
use App\Modules\Telework\Notifications\TeleworkDigest;
use App\Modules\Telework\Notifications\TeleworkMoved;
use App\Modules\Tenancy\Data\CompanySummary;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Notifications\CompanyReactivated;
use App\Modules\Tenancy\Notifications\CompanyRestricted;
use App\Modules\Tenancy\Notifications\InvitationEmail;
use App\Modules\Tenancy\Notifications\OwnerReplaced;
use App\Modules\Tenancy\Notifications\ToolsChanged;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;

/*
 * Every email Humetría sends, in one layout (decision A15, boards V3-Correos and V4-Correos-2): one button, the gray seal
 * «hecho con humetría», and the company's initials and name when it is the company's; Humetría's logo when it is not, as
 * the complaint receipts, which never name the company.
 */

function inventoryCompany(): CompanySummary
{
    return new CompanySummary('t', 'Autopartes Demo', 'autopartes', false);
}

/** @return array<string, array{Closure(): Notification, bool}> the notification, and whether it is the company's */
function inventory(): array
{
    $company = inventoryCompany();
    $url = 'https://humetria.test/x';

    return [
        'survey invitation' => [fn () => new SurveyInvitation(SurveyEmail::Invitation, 'tok', 'Ana', $company, null, 'Planta', CarbonImmutable::parse('2026-12-01'), 15, 5), true],
        'climate invitation' => [fn () => new App\Modules\Engagement\Notifications\SurveyInvitation(false, 'tok', 'Ana', $company, null, CarbonImmutable::parse('2026-12-01'), App\Modules\Engagement\Enums\SurveyKind::Climate, 5), true],
        'climate reminder' => [fn () => new App\Modules\Engagement\Notifications\SurveyInvitation(true, 'tok', 'Ana', $company, null, CarbonImmutable::parse('2026-12-01'), App\Modules\Engagement\Enums\SurveyKind::Climate, 5), true],
        'custom survey invitation' => [fn () => new App\Modules\Surveys\Notifications\SurveyInvitation(false, 'tok', 'Ana', $company, null, CarbonImmutable::parse('2026-12-01'), App\Modules\Surveys\Enums\SurveyMode::Anonymous, 5), true],
        'custom survey reminder' => [fn () => new App\Modules\Surveys\Notifications\SurveyInvitation(true, 'tok', 'Ana', $company, null, CarbonImmutable::parse('2026-12-01'), App\Modules\Surveys\Enums\SurveyMode::Anonymous, 5), true],
        'climate sensitive mentions' => [fn () => new App\Modules\Engagement\Notifications\SensitiveMentions($company, 'Clima · noviembre 2026', $url), true],
        'climate manager feedback' => [fn () => new App\Modules\Engagement\Notifications\ManagerFeedbackReady($company, 'Marta', 'Clima · noviembre 2026', $url), true],
        'progress digest' => [fn () => new ProgressDigest($company, 'Planta', 3, 10, 5, [], ['name' => 'Ventas', 'pending' => 7], 7, $url), true],
        'next evaluation due' => [fn () => new App\Modules\Campaigns\Notifications\NextEvaluationDue($company, ['Planta Norte', 'Planta Sur'], '4 ene 2027', $url), true],
        'complaint received' => [fn () => new ComplaintReceived($url, 3, 30), false],
        'complaints digest' => [fn () => new ComplaintsDigest($company, 'Olga', 1, ['Tienes 1 caso nuevo.'], $url), true],
        'daily cap' => [fn () => new DailyCapReached($company, 20, $url), true],
        'handlers changed' => [fn () => new HandlersChanged($company, 'Rita', true, $url), true],
        'news on your case' => [fn () => new NewsOnYourCase($url), false],
        'you were designated' => [fn () => new YouWereDesignated($company, 'Rita', 'de todo', $url), true],
        'disclosure digest' => [fn () => new DisclosureDigest($company, ['1 centro sin política.'], $url, ['confirmed' => 1, 'total' => 3, 'pending' => 2], $url), true],
        'policy to confirm' => [fn () => new PolicyToConfirm($url, 'Ana', $company), true],
        'climate feedback published' => [fn () => new App\Modules\Engagement\Notifications\FeedbackPublished($url, 'Ana', $company), true],
        'pulse upcoming' => [fn () => new App\Modules\Engagement\Notifications\PulseUpcoming($company, CarbonImmutable::parse('2026-12-15'), 'Recorrido', 10, 2, $url), true],
        'program digest' => [fn () => new ProgramDigest($company, 'Olga', ['1 acción vencida.'], $url), true],
        'closing summary' => [fn () => new ClosingSummary($company, 'Planta', 8, 10, null, null, true, 0, 5, $url), true],
        'referral follow-up' => [fn () => new ReferralFollowUp($company, $url), true],
        'support waiting' => [fn () => new SupportWaiting($url, 'Ana', $company), true],
        'risks to confirm' => [fn () => new RisksToConfirm($url, 'Ana', $company), true],
        'standing questions' => [fn () => new App\Modules\Seating\Notifications\StandingQuestions($company, 'Aitor', $url), true],
        'seating digest' => [fn () => new SeatingDigest($company, 'Olga', ['1 puesto sin evaluar.'], $url), true],
        'signup requests digest' => [fn () => new SignupRequestsDigest($company, 'Olga', 2, ['Planta Apodaca: 2'], $url), true],
        'accident reported' => [fn () => new AccidentReported($company, 'Hugo', 'Planta', '25 feb', $url), true],
        'documents to confirm' => [fn () => new DocumentsToConfirm($url, 'Cora', $company, ['Política · versión 1']), true],
        'notice answered' => [fn () => new NoticeAnswered($url, 'Ana', $company), true],
        'portal invitation' => [fn () => new PortalInvitation($url, 'Ana', $company), true],
        'portal reminder' => [fn () => new PortalReminder($url, 'Ana', $company, new PortalPendingData([], [])), true],
        'telework digest' => [fn () => new TeleworkDigest($company, 'Olga', ['1 lista por revisar.'], $url), true],
        'telework moved' => [fn () => new TeleworkMoved($company, 'Ana', 'A', 'B', $url), true],
        'onboarding document rejected' => [fn () => new App\Modules\Onboarding\Notifications\DocumentRejected($company, 'Ana', 'Comprobante de domicilio', 'No se lee', 'La foto salió borrosa.', $url), true],
        'onboarding documents requested' => [fn () => new App\Modules\Onboarding\Notifications\OnboardingDocumentsRequested($company, 'Ana', $url), true],
        'onboarding documents reminder' => [fn () => new App\Modules\Onboarding\Notifications\OnboardingDocumentsReminder($company, 'Ana', 2, $url), true],
        'onboarding first day reminder' => [fn () => new App\Modules\Onboarding\Notifications\FirstDayReminder($company, 'Ana', 'lunes 7 de diciembre', $url), true],
        'onboarding contract acknowledgement requested' => [fn () => new App\Modules\Onboarding\Notifications\ContractAcknowledgementRequested($company, 'Ana', $url), true],
        'worker access link requested' => [fn () => new App\Modules\WorkerAccess\Notifications\AccessLinkRequested($url, 'Ana', $company), true],
        'worker access key registered' => [fn () => new App\Modules\WorkerAccess\Notifications\KeyRegistered('iPhone', CarbonImmutable::parse('2026-11-16 15:00:00', 'UTC'), 'Ana', $company, $url), true],
        'worker access app phone registered' => [fn () => new App\Modules\WorkerAccess\Notifications\AppPhoneRegistered('Pixel 9', CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'), 'Ana', $company, $url), true],
        'worker access invitation' => [fn () => new App\Modules\WorkerAccess\Notifications\WorkerInvitation($url, 'Ana', $company), true],
        'worker access invitation with its code and QR' => [fn () => new App\Modules\WorkerAccess\Notifications\WorkerInvitation($url, 'Ana', $company, null, 'K7Q4-MP2X'), true],
        'worker access key disowned' => [fn () => new App\Modules\WorkerAccess\Notifications\KeyDisowned('Ana', 'iPhone', $company), true],
        'worker access proof code' => [fn () => new App\Modules\WorkerAccess\Notifications\ProofCode('123456', 'Ana', $company), true],
        'leave request to decide' => [fn () => new App\Modules\Leave\Notifications\RequestToDecide($url, $company, 'Beto', 'Ana', new App\Modules\Leave\Support\RequestSummary(true, CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-20'), 9, true)), true],
        'expense to approve' => [fn () => new App\Modules\Expenses\Notifications\ExpenseToApprove($url, $company, 'Beto', 'Ana', 'Anticipo', 4_200_00), true],
        'expense to release' => [fn () => new App\Modules\Expenses\Notifications\ExpenseToRelease($url, $company, 'Carla', 'Ana', 'Anticipo', 4_200_00, false), true],
        'expense needs owner' => [fn () => new App\Modules\Expenses\Notifications\ExpenseNeedsOwner($url, $company, 'Olga', 'Ana', 'Anticipo', 4_200_00), true],
        'expense decided' => [fn () => new App\Modules\Expenses\Notifications\ExpenseDecided($url, $company, 'Ana', App\Modules\Expenses\Enums\RequestKind::Advance, 4_200_00, App\Modules\Expenses\Enums\RequestStatus::Released, null), true],
        'expense proof reminder' => [fn () => new App\Modules\Expenses\Notifications\ExpenseProofReminder($url, $company, 'Ana', 4_200_00, CarbonImmutable::parse('2026-11-25'), false), true],
        'expense overdue alert' => [fn () => new App\Modules\Expenses\Notifications\ExpenseOverdueAlert($url, $company, 'Carla', 'Ana', 4_200_00, CarbonImmutable::parse('2026-11-25')), true],
        'expense receipt rejected' => [fn () => new App\Modules\Expenses\Notifications\ExpenseReceiptRejected($url, $company, 'Ana', 'Hospedaje', 3_000_00, 'La foto no se lee.'), true],
        'expense drafts prune warning' => [fn () => new App\Modules\Expenses\Notifications\ExpenseDraftsPruneWarning($url, $company, 'Ana', 2, 1, CarbonImmutable::parse('2026-11-27')), true],
        'expense drafts on leave' => [fn () => new App\Modules\Expenses\Notifications\ExpenseDraftsOnLeave($url, $company, 'Carla', 'Ana', 2, 1_550_50, CarbonImmutable::parse('2026-12-19')), true],
        'leave request escalated' => [fn () => new App\Modules\Leave\Notifications\RequestEscalated($url, $company, 'Ana', App\Modules\Leave\Enums\EscalationReason::Timeout, new App\Modules\Leave\Support\RequestSummary(false, CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-20'), 9, null)), true],
        'leave request cancelled' => [fn () => new App\Modules\Leave\Notifications\RequestCancelled($url, $company, 'Beto', 'Ana', new App\Modules\Leave\Support\RequestSummary(true, CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-20'), 9, true)), true],
        'leave request withdrawn' => [fn () => new App\Modules\Leave\Notifications\RequestWithdrawn($url, $company, 'Ana', new App\Modules\Leave\Support\RequestSummary(true, CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-20'), 9, true)), true],
        'leave request decided' => [fn () => new App\Modules\Leave\Notifications\RequestDecided($url, $company, 'Ana', new App\Modules\Leave\Support\RequestSummary(true, CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-20'), 9, true), false, 'Cierre de mes'), true],
        'attendance correction answered' => [fn () => new App\Modules\Attendance\Notifications\CorrectionAnswered($url, 'Ana', $company), true],
        'attendance overtime answered' => [fn () => new App\Modules\Attendance\Notifications\OvertimeAnswered($url, 'Ana', $company), true],
        'vacation days granted' => [fn () => new App\Modules\Leave\Notifications\DaysGranted($url, $company, 'Ana', 14), true],
        'vacation days expiring' => [fn () => new App\Modules\Leave\Notifications\DaysExpiring($url, $company, 'Ana', 3, CarbonImmutable::parse('2026-04-13')), true],
        'attendance dispute answered' => [fn () => new App\Modules\Attendance\Notifications\DisputeAnswered($url, 'Ana', $company), true],
        'attendance missing exit' => [fn () => new App\Modules\Attendance\Notifications\MissingExit($url, 'Ana', $company, 'lunes 9 de noviembre'), true],
        'attendance week to confirm' => [fn () => new App\Modules\Attendance\Notifications\WeekToConfirm($url, 'Ana', $company), true],
        'attendance mark corrected' => [fn () => new App\Modules\Attendance\Notifications\MarkCorrectedNotice($url, 'Ana', $company, 'martes 3 de noviembre'), true],
        'demo requested' => [fn () => new DemoRequested('Empresa Ejemplo', 'Ana López', 'id'), false],
        'new conversation message' => [fn () => new App\Modules\Conversations\Notifications\NewConversationMessage('Empresa Ejemplo', 'id'), false],
        'company restricted' => [fn () => new CompanyRestricted($company, TenantRestriction::Suspended, 'Falta de pago', 'soporte@humetria.mx'), true],
        'company reactivated' => [fn () => new CompanyReactivated($company, 'soporte@humetria.mx'), true],
        'trial extended' => [fn () => new App\Modules\Tenancy\Notifications\TrialExtended($company, '2 de diciembre'), true],
        'access ending' => [fn () => new App\Modules\Tenancy\Notifications\AccessEnding($company, '1 de enero', false), true],
        'tools changed' => [fn () => new ToolsChanged($company, ['Ley Silla'], ['Asistencia'], '1 dic 2026', false, 'soporte@humetria.mx'), true],
        'owner replaced' => [fn () => new OwnerReplaced($company, 'Pedro'), true],
        'invitation' => [fn () => new InvitationEmail('Autopartes Demo', 'ana@x.mx', 'tok', CarbonImmutable::now()->addDays(7), new App\Modules\Tenancy\Data\CompanyRoleSummary('hr', TenantRole::Hr->label(), true), null, 1, 3), false],
    ];
}

it('lays out every email the same way: one button and the seal', function (Closure $make, bool $companys): void {
    $html = (string) $make()->toMail(new AnonymousNotifiable)->render();

    expect(substr_count($html, 'class="button button-'))->toBe(1)
        ->and($html)->toContain('class="button button-primary"')
        ->toMatch('#<p class="seal"[^>]*><a href="https?://[^"]+/\?utm_source=sello&amp;utm_medium=correo&amp;utm_campaign=hecho-con&amp;utm_content=correo" target="_blank" rel="noopener noreferrer"[^>]*>hecho con <strong[^>]*>humetría</strong></a></p>#');

    if ($companys) {
        expect($html)->toContain('Autopartes Demo</span>')->not->toContain('alt="Humetría"');
    } else {
        expect($html)->toContain('alt="Humetría"')->not->toContain('<span class="company-name"');
    }
})->with(inventory());

// H-13: the link spelled out sat against its sentence in the plain-text email («navegador:https://…»).
it('keeps a space between the sentence and the link spelled out under the button', function (Closure $make): void {
    $html = (string) $make()->toMail(new AnonymousNotifiable)->render();

    expect($html)->toMatch('#navegador: <br><a href="https?://[^"]+"#')->not->toContain('navegador:<br>');
})->with([
    'survey invitation reminder' => [fn () => new SurveyInvitation(SurveyEmail::Reminder, 'tok', 'Ana', inventoryCompany(), null, 'Planta', CarbonImmutable::parse('2026-12-01'), 15, 5)],
]);

// E-12: what a person of the company receives speaks of «usted», the spelled-out link included. The Comisión's «documents to
// confirm» is written in the panel voice (AcknowledgementsTest) and stays out.
it('speaks to the worker as usted under the button too', function (Closure $make): void {
    $html = (string) $make()->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('copie este enlace en su navegador')->not->toContain('en tu navegador');
})->with(array_map(fn (array $row): array => [$row[0]], array_intersect_key(inventory(), array_flip([
    'vacations portal link', 'leave request decided', 'leave request to decide', 'expense to approve', 'expense decided', 'expense proof reminder', 'expense receipt rejected', 'expense drafts prune warning',
    'policy to confirm', 'support waiting', 'risks to confirm', 'standing questions', 'portal invitation', 'portal link', 'portal reminder',
    'notice answered', 'attendance correction answered', 'attendance mark corrected', 'attendance dispute answered', 'attendance missing exit', 'attendance week to confirm', 'vacation days granted', 'vacation days expiring', 'climate feedback published', 'worker access link requested', 'worker access key registered', 'worker access invitation', 'worker access invitation with its code and QR', 'worker access proof code',
    'onboarding document rejected',
]))));

it('opens the panel from the button of an email a company sends, never «Abrir Humetría»', function (Closure $make, bool $companys): void {
    $notification = $make();
    $mail = $notification->toMail(new AnonymousNotifiable);

    // What the platform itself tells a company (Tenancy) may name it: the button opens Humetría's login.
    $speaksForTheCompany = $companys && ! str_starts_with($notification::class, 'App\\Modules\\Tenancy\\');

    expect($speaksForTheCompany ? $mail->actionText : null)->not->toBe('Abrir Humetría');
})->with(inventory());

it('names the panel in the button of the digests', function (Closure $make): void {
    expect($make()->toMail(new AnonymousNotifiable)->actionText)->toBe('Abrir el panel');
})->with([
    'disclosure' => [fn () => new DisclosureDigest(inventoryCompany(), ['1 centro sin política.'], 'https://humetria.test/x', ['confirmed' => 1, 'total' => 3, 'pending' => 0], 'https://humetria.test/x')],
    'program' => [fn () => new ProgramDigest(inventoryCompany(), 'Olga', ['1 acción vencida.'], 'https://humetria.test/x')],
    'seating' => [fn () => new SeatingDigest(inventoryCompany(), 'Olga', ['1 puesto sin evaluar.'], 'https://humetria.test/x')],
    'telework' => [fn () => new TeleworkDigest(inventoryCompany(), 'Olga', ['1 lista por revisar.'], 'https://humetria.test/x')],
    'signup requests' => [fn () => new SignupRequestsDigest(inventoryCompany(), 'Olga', 2, ['Planta Apodaca: 2'], 'https://humetria.test/x')],
]);
