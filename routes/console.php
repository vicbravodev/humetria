<?php

declare(strict_types=1);

use App\Modules\Announcements\Support\LiveNotices;
use App\Modules\Attendance\Actions\CloseDays;
use App\Modules\Attendance\Actions\DispatchCloseDays;
use App\Modules\Attendance\Actions\DispatchOvertimeSync;
use App\Modules\Attendance\Actions\ForgetMarkPositions;
use App\Modules\Attendance\Actions\PurgeReportPdfs;
use App\Modules\Billing\Actions\ExpireUsageReservations;
use App\Modules\Billing\Actions\MeasureStorage;
use App\Modules\Billing\Actions\ReconcileWhatsApp;
use App\Modules\Billing\Actions\ReleaseBulkHolds;
use App\Modules\Billing\Actions\RenewSubscriptions;
use App\Modules\Billing\Actions\SendBillingNotices;
use App\Modules\Campaigns\Actions\CloseExpiredCampaigns;
use App\Modules\Campaigns\Actions\RemindNextEvaluations;
use App\Modules\Campaigns\Actions\SendProgressDigests;
use App\Modules\Complaints\Actions\PurgeComplaints;
use App\Modules\Complaints\Actions\ReleaseHeldComplaints;
use App\Modules\Complaints\Actions\SendComplaintDigests;
use App\Modules\Conversations\Actions\PurgeConversations;
use App\Modules\Demos\Actions\EndStaleDemoSession;
use App\Modules\Demos\Actions\ForgetAdClicks;
use App\Modules\Disclosure\Actions\SendDisclosureDigests;
use App\Modules\Engagement\Actions\AnnounceUpcomingPulses;
use App\Modules\Engagement\Actions\CloseExpiredSurveys;
use App\Modules\Engagement\Actions\LaunchScheduledPulses;
use App\Modules\Engagement\Support\Results\ItemStatisticsReport;
use App\Modules\Expenses\Actions\PruneDrafts;
use App\Modules\Expenses\Actions\RouteRequests as RouteExpenseRequests;
use App\Modules\Interventions\Actions\SendProgramDigests;
use App\Modules\Leave\Actions\GrantEntitlements;
use App\Modules\Leave\Actions\RouteRequests;
use App\Modules\Messaging\Actions\ForgetRecipient;
use App\Modules\Messaging\Actions\PurgeMessaging;
use App\Modules\Messaging\Actions\ReconcileUnknown;
use App\Modules\Messaging\Actions\ReplayOrphanEvents;
use App\Modules\Messaging\Actions\ResumeWhatsApp;
use App\Modules\Messaging\Actions\WatchFailures;
use App\Modules\Onboarding\Actions\RemindNewcomers;
use App\Modules\Operations\Contracts\SchedulerHeartbeat;
use App\Modules\Organization\Actions\PurgeSignupRequests;
use App\Modules\Organization\Actions\RehashIdentityDocuments;
use App\Modules\Organization\Actions\SendSignupDigests;
use App\Modules\Recruitment\Actions\RemindExpiringOffers;
use App\Modules\Recruitment\Actions\RemindInterviews;
use App\Modules\Recruitment\Actions\RemindPendingRequisitions;
use App\Modules\Recruitment\Jobs\BlockExpiredCandidates;
use App\Modules\Recruitment\Jobs\DeleteBlockedCandidates;
use App\Modules\Recruitment\Jobs\RemindTalentPoolRenewal;
use App\Modules\Results\Actions\RemindReferrals;
use App\Modules\Seating\Actions\RemindStandingQuestions;
use App\Modules\Seating\Actions\ScheduleSeatingChecks;
use App\Modules\Seating\Actions\SendSeatingDigests;
use App\Modules\Surveys\Actions\CloseExpiredApplications;
use App\Modules\Surveys\Actions\OpenDueApplications;
use App\Modules\Telework\Actions\RemindUnansweredAccidents;
use App\Modules\Telework\Actions\ScheduleReviews;
use App\Modules\Telework\Actions\SendTeleworkDigests;
use App\Modules\Tenancy\Actions\AskOwnersToReaccept;
use App\Modules\Tenancy\Actions\WarnAccessEnding;
use App\Modules\Tenancy\Contracts\CompanyRegistry;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('engagement:item-stats {survey}', function (string $survey, ItemStatisticsReport $report): int {
    $lines = $report->lines($survey);

    if ($lines === null) {
        $this->error('No hay una encuesta con ese id.');

        return 1;
    }

    foreach ($lines as $line) {
        $this->line($line);
    }

    return 0;
})->purpose('Print, per question of a survey, how many were shown it, answered and skipped it (for the pilot)');

// PostHog alerts when this line stops arriving: the scheduler (or its container) is down (docs/operations/observability.md).
// After rotating APP_KEY: the fingerprints of CURP, RFC and NSS with the new key (docs/operations/app-key.md).
Artisan::command('organization:rehash-identity-documents', function (RehashIdentityDocuments $rehash): void {
    $this->info("Huellas recalculadas: {$rehash->handle()} personas.");
})->purpose('Recalcula las huellas de CURP, RFC y NSS con la APP_KEY actual');

Artisan::command('schedule:heartbeat', function (SchedulerHeartbeat $heartbeat): void {
    Log::info('schedule.heartbeat');
    $heartbeat->beat();
})->purpose('Log that the scheduler is alive');

Artisan::command('campaigns:close-expired', function (CloseExpiredCampaigns $closeExpired): void {
    $this->info('Evaluaciones cerradas: '.$closeExpired->handle());
})->purpose('Close the evaluations whose last day is over');

Artisan::command('campaigns:send-digests', function (SendProgressDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email each owner how far its open evaluations got');

Artisan::command('campaigns:remind-next-evaluations', function (RemindNextEvaluations $remind): void {
    $this->info('Avisos de la próxima evaluación: '.$remind->handle());
})->purpose('Tell each owner of the centers whose NOM-035 evaluation turns two years old in 60 days');

Artisan::command('interventions:send-digests', function (SendProgramDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email each owner and each responsible what waits for them in the Programas de intervención of NOM-035');

Artisan::command('disclosure:send-digests', function (SendDisclosureDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email each owner what waits in the policy of prevention and its disclosure: centers without policy, results not published, a link about to expire (counts only)');

Artisan::command('telework:schedule-reviews', function (ScheduleReviews $schedule): void {
    $this->info('Listas de la Sección II pedidas: '.$schedule->handle());
})->purpose('Ask for the periodic Sección II of the workplaces whose validation lapses within 30 days');

Artisan::command('telework:send-digests', function (SendTeleworkDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email the owner and each Comisión member what waits for them in NOM-037');

Artisan::command('results:remind-referrals', function (RemindReferrals $remind): void {
    $this->info('Recordatorios de canalización enviados: '.$remind->handle());
})->purpose('Remind whoever channeled a person, once, to ask how they are on the day they asked for');

Artisan::command('telework:remind-accidents', function (RemindUnansweredAccidents $remind): void {
    $this->info('Recordatorios de accidentes enviados: '.$remind->handle());
})->purpose('Remind RH, once, of each accident notice nobody answered in three days');

Artisan::command('seating:schedule-checks', function (ScheduleSeatingChecks $schedule): void {
    $this->info('Evaluaciones marcadas por reevaluar: '.$schedule->handle());
})->purpose('Mark for reassessment the current assessments that turn a year old');

Artisan::command('complaints:send-digests', function (SendComplaintDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email each handler of the complaints channel how many cases are new, answered or past their deadline (counts only)');

Artisan::command('complaints:purge', function (PurgeComplaints $purge): void {
    $this->info('Casos purgados: '.$purge->handle());
})->purpose('Delete the content of the complaints closed longer ago than their company keeps them, leaving a skeleton with no personal data');

Artisan::command('complaints:release-held', function (ReleaseHeldComplaints $release): void {
    $this->info('Quejas liberadas: '.$release->handle());
})->purpose('Release the complaints held past the daily cap of earlier days: assign them to their handlers as any other that arrives');

Artisan::command('seating:send-digests', function (SendSeatingDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email the owner and each Comisión member what waits for them in Ley Silla');

Artisan::command('seating:remind-questions', function (RemindStandingQuestions $remind): void {
    $this->info('Recordatorios de las 2 preguntas: '.$remind->handle());
})->purpose('Remind the people whose Ley Silla assessment started a week or two ago of their 2 questions, while it waits');

Artisan::command('attendance:close-days', function (CloseDays $closeDays): void {
    $this->info('Días cerrados: '.$closeDays->handle());
})->purpose('Close the day before yesterday for every active person with a mark that day or a working day by their schedule (the registro de jornada), each center at its own today');

Artisan::command('attendance:dispatch-close-days', function (DispatchCloseDays $dispatch): void {
    $this->info('Cierres encolados: '.$dispatch->handle());
})->purpose('Queue the nightly close of each work center whose own clock passed 00:15, once per local day');

Artisan::command('attendance:dispatch-overtime-sync', function (DispatchOvertimeSync $dispatch): void {
    $this->info('Empresas encoladas: '.$dispatch->handle());
})->purpose('Queue the sync of the last five weeks of days with overtime of each company where the company or a center asks to authorize it');

Artisan::command('attendance:purge-report-pdfs', function (PurgeReportPdfs $purge): void {
    $this->info('PDF del reporte borrados: '.$purge->handle());
})->purpose('Delete the PDFs of the report for the authority past their 24 hours, and those that failed or did not finish within a day');

Artisan::command('attendance:forget-positions', function (ForgetMarkPositions $forget): void {
    $this->info('Ubicaciones borradas: '.$forget->handle());
})->purpose('Clear the position of every mark older than its company keeps it (retention_months); the time, type and method stay as evidence');

Artisan::command('leave:grant-entitlements', function (GrantEntitlements $grant): void {
    $this->info('Periodos otorgados: '.$grant->handle());
})->purpose('Grant each active person the vacation period of every anniversary they reached since their company started using Vacaciones');

Artisan::command('engagement:close-expired', function (CloseExpiredSurveys $closeExpired): void {
    $this->info('Encuestas cerradas: '.$closeExpired->handle());
})->purpose('Close the climate and pulse surveys whose last day is over');

Artisan::command('surveys:open-due', function (OpenDueApplications $open): void {
    $this->info('Aplicaciones abiertas: '.$open->handle());
})->purpose('Open the scheduled custom survey applications whose first day came in Mexico');

Artisan::command('surveys:close-expired', function (CloseExpiredApplications $close): void {
    $this->info('Aplicaciones cerradas: '.$close->handle());
})->purpose('Close the custom survey applications whose last day is over in Mexico');

Artisan::command('engagement:launch-pulses', function (LaunchScheduledPulses $launch): void {
    $this->info('Pulsos lanzados: '.$launch->handle());
})->purpose('Launch the pulse of every company whose schedule is due today, and move its next date ahead');

Artisan::command('engagement:announce-pulses', function (AnnounceUpcomingPulses $announce): void {
    $this->info('Avisos enviados: '.$announce->handle());
})->purpose('Tell owner and hr, three days before, that the scheduled pulse goes out, with the commitments still open');

Artisan::command('announcements:refresh', function (LiveNotices $notices): void {
    $notices->refresh();
})->purpose('Rebuild from their tables the notices and the maintenance the panels read from the cache, so a flushed cache is back within a minute');

Artisan::command('demos:forget-ad-clicks', function (ForgetAdClicks $forget): void {
    $this->info('Identificadores de clic olvidados: '.$forget->handle());
})->purpose('Forget the Google Ads click id of every demo request older than 90 days, as the privacy notice promises');

Artisan::command('recruitment:remind-requisitions', function (RemindPendingRequisitions $remind): void {
    $this->info('Requisiciones recordadas: '.$remind->handle());
})->purpose('Remind whoever approves requisitions of each one that waited five days without an answer, once');

Artisan::command('recruitment:remind-interviews', function (RemindInterviews $remind): void {
    $this->info('Entrevistas recordadas: '.$remind->handle());
})->purpose('Remind each candidate, once, of their interview tomorrow that was not cancelled');

Artisan::command('recruitment:remind-offers', function (RemindExpiringOffers $remind): void {
    $this->info('Propuestas recordadas: '.$remind->handle());
})->purpose('Remind each candidate, once, of their offer sent that runs out within 2 business days');

Artisan::command('recruitment:block-candidates', function (): void {
    BlockExpiredCandidates::dispatch();
    $this->info('Bloqueo de candidatos encolado');
})->purpose('Block the candidates whose retention period (or talent pool) ended: out of every list, search and link');

Artisan::command('recruitment:delete-candidates', function (): void {
    DeleteBlockedCandidates::dispatch();
    $this->info('Borrado de candidatos encolado');
})->purpose('Erase the candidates blocked longer than their company\'s block, with their applications and files; the stage history keeps its frozen copy');

Artisan::command('recruitment:remind-talent-pool', function (): void {
    RemindTalentPoolRenewal::dispatch();
    $this->info('Recordatorios de la bolsa de talento encolados');
})->purpose('Ask each candidate whose talent pool consent ends in 30 days to renew it, once');
Artisan::command('demo:end-stale-session', function (EndStaleDemoSession $end): void {
    $this->info(match ($end->handle()) {
        'expired' => 'Sesión vencida: terminando.',
        'failed' => 'Sesión atorada preparándose: marcada fallida.',
        'retried' => 'Sesión atorada terminándose: reinicio de nuevo.',
        'deferred' => 'La demo está ocupada: se intenta de nuevo en una hora.',
        'none' => 'Sin cambios.',
    });
})->purpose('End the demo session open for more than 24 hours (its reset wipes what the audience left), and free the lock of one stuck because its run died');

Artisan::command('onboarding:remind-newcomers', function (RemindNewcomers $remind): void {
    $this->info('Recordatorios de ingreso: '.$remind->handle());
})->purpose('Remind each new person of the documents they still owe, every 3 business days and twice at most, and of their first day the business day before');

Artisan::command('leave:route-requests', function (RouteRequests $route): void {
    $done = $route->handle();
    $this->info("Solicitudes disfrutadas: {$done['taken']}, reasignadas: {$done['reassigned']}, escaladas a RH: {$done['escalated']}");
})->purpose('Mark the vacations that ended as taken, give each waiting request to the manager the person has today, and pass to RH the ones no manager answered in time');

Artisan::command('expenses:route-requests', function (RouteExpenseRequests $route): void {
    $done = $route->handle();
    $this->info("Solicitudes movidas: {$done['moved']}, avisos al dueño: {$done['ownerAlerts']}, recordatorios: {$done['reminders']}, vencidas: {$done['overdue']}");
})->purpose('Move each expense request whose manager cannot take it or let it run out to the next one up, tell the owner what accounting cannot take, remind of the proof due soon and mark the advances overdue');

Artisan::command('expenses:prune-drafts', function (PruneDrafts $prune): void {
    $done = $prune->handle();
    $this->info("Gastos por enviar avisados: {$done['warned']}, borrados: {$done['pruned']}, de bajas avisados: {$done['noticed']}");
})->purpose('Drop the expenses people keep to ask for later and left unchanged 90 days, warning each person 7 days before, and tell HR and accounting of the ones of people who left');

// Sessions of the app that ended more than a day ago.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:40')->onOneServer()->withoutOverlapping();
Schedule::command('campaigns:close-expired')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('campaigns:send-digests')->weeklyOn(1, '9:00')->timezone(config()->string('app.display_timezone'))->onOneServer();
Schedule::command('campaigns:remind-next-evaluations')->dailyAt('08:15')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('interventions:send-digests')->weeklyOn(1, '9:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('disclosure:send-digests')->weeklyOn(1, '9:45')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('telework:schedule-reviews')->dailyAt('07:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('telework:send-digests')->dailyAt('08:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('results:remind-referrals')->dailyAt('08:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('telework:remind-accidents')->dailyAt('08:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('seating:schedule-checks')->dailyAt('07:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('seating:remind-questions')->dailyAt('09:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('seating:send-digests')->dailyAt('08:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('complaints:send-digests')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('complaints:release-held')->dailyAt('00:10')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// A session nobody ended does not linger: at most a day and an hour, and one stuck because its run died at most an hour more.
Schedule::command('demo:end-stale-session')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('demos:forget-ad-clicks')->dailyAt('03:20')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('complaints:purge')->dailyAt('03:15')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// Each company's marks lose their position once its retention ends (criterio 7.1); the rest of each mark stays.
Schedule::command('attendance:forget-positions')->dailyAt('03:35')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// Each center shortly after its own midnight (design of time zones §4, phase 3): every 15 minutes the dispatcher queues the
// centers whose clock passed 00:15, once per local day (local_runs); a tick missed is made up by the next one.
// The PDFs of the report for the authority live 24 hours (Séptima V): each hour, off the hour.
Schedule::command('attendance:purge-report-pdfs')->hourlyAt(17)->onOneServer()->withoutOverlapping();
Schedule::command('attendance:dispatch-close-days')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
// The days with overtime to authorize follow the marks added live too (criterio 2.10): the last five weeks, every night.
Schedule::command('attendance:dispatch-overtime-sync')->dailyAt('04:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// A restore, a manual fix or a bug can leave a counter of people or centers off: recount every night, after the day is closed.
Schedule::command('humetria:reconcile-limits')->dailyAt('03:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Artisan::command('billing:expire-usage-reservations', function (ExpireUsageReservations $expire): void {
    $this->info('Reservas vencidas: '.$expire->handle());
})->purpose('Give back the holds of calls nobody settled or released in time, without counting them as used');

// A call that died mid-answer leaves its hold on the quota: give it back every ten minutes.
Schedule::command('billing:expire-usage-reservations')->everyTenMinutes()->onOneServer()->withoutOverlapping();
Artisan::command('billing:measure-storage', function (MeasureStorage $measure): void {
    $this->info('Empresas medidas: '.$measure->handle());
})->purpose('Measure the files each company keeps (everything under its prefix on the module disks) and set the month\'s figure');

// After the day is closed and the limits recounted: sum the real size of the files of every company.
Schedule::command('billing:measure-storage')->dailyAt('03:45')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Artisan::command('tenancy:warn-access-ending', function (WarnAccessEnding $warn): void {
    $this->info('Avisos: '.$warn->handle());
})->purpose('Tell the owner and the superadmins, 7 days and 1 day before, that a company\'s access or trial ends');
Schedule::command('tenancy:warn-access-ending')->dailyAt('09:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Artisan::command('tenancy:ask-whatsapp-consent', function (AskOwnersToReaccept $ask): void {
    $this->info('Avisos: '.$ask->handle());
})->purpose('Mail once the owner of each company whose WhatsApp waits for the current words to accept them');
Schedule::command('tenancy:ask-whatsapp-consent')->dailyAt('09:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Artisan::command('billing:renew', function (RenewSubscriptions $renew): void {
    $summary = $renew->handle();
    $this->info("Borradores: {$summary->drafted}; ya hechos: {$summary->alreadyDrafted}; planes terminados: {$summary->ended}; omitidas: ".count($summary->skipped));
})->purpose('At the cut, end the cancellations scheduled for it and draft the month of every company that pays, for a person to review and issue');

// The cut is the first of the month, Mexico City, but it runs every night: a run again changes nothing, so a night the scheduler
// missed is made up by the next one, and a plan that starts mid-month gets its prorated first month the night after.
Schedule::command('billing:renew')->dailyAt('02:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Artisan::command('billing:notify', function (SendBillingNotices $notices): void {
    $this->info('Avisos: '.$notices->handle());
})->purpose('Email each account the next amount and the loss of the channel discount before the cut, and a balance past due; once each');

Schedule::command('billing:notify')->dailyAt('09:15')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// By hand, once a month, when Meta's invoice is in: it writes nothing, it says what to credit and what the platform spent.
Artisan::command('billing:whatsapp-reconcile {month : El mes, como 2026-11}', function (ReconcileWhatsApp $reconcile, CompanyRegistry $companies): int {
    $argument = $this->argument('month');

    try {
        $month = CarbonImmutable::createFromFormat('!Y-m', is_string($argument) ? $argument : '', config()->string('app.display_timezone'));
    } catch (InvalidFormatException) {
        $month = null;
    }

    if ($month === null) {
        $this->error('El mes se escribe como 2026-11.');

        return Command::FAILURE;
    }

    $report = $reconcile->handle($month);
    $names = $companies->many(array_column($report['companies'], 'tenantId'));

    foreach ($report['companies'] as $row) {
        $this->line(($names[$row['tenantId']]->tradeName ?? $row['tenantId']).": {$row['charged']} cobrados, {$row['undelivered']} sin entregar, crédito sugerido {$row['creditCents']} centavos");
    }

    $this->info("Costo de Meta del mes: {$report['platformCostCents']} centavos");

    return Command::SUCCESS;
})->purpose('For a month, per company: WhatsApp messages charged, the ones never delivered and the credit that suggests; and the platform cost to compare with Meta\'s invoice');

Artisan::command('billing:release-holds', function (ReleaseBulkHolds $release): void {
    $this->info('Reservas liberadas: '.$release->handle());
})->purpose('Give back the campaign mail and WhatsApp messages a bulk send held and nobody used');

// After the day's messages have gone out: what a send held and nothing took (people without an address or a phone) goes back to the quota.
Schedule::command('billing:release-holds')->dailyAt('03:50')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// After local midnight, so the anniversary of the day is granted on its day; a run again grants nothing twice and a day
// it did not run is made up the next one.
Schedule::command('leave:grant-entitlements')->dailyAt('00:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// After the grant: what ended yesterday becomes taken, and a request nobody answered reaches RH first thing in the day.
Schedule::command('leave:route-requests')->dailyAt('00:40')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// After Vacaciones: who is away today is known, and a step nobody answered moves up first thing in the day.
Schedule::command('expenses:route-requests')->dailyAt('00:50')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// After Gastos routes its requests: what a person kept to ask for later and left 90 days goes with its files; a run again drops
// nothing twice, and the warning the night marks waits until 8 in the morning.
Schedule::command('expenses:prune-drafts')->dailyAt('01:10')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// In the local morning, after 8: the reminders reach the person at the start of the working day; a run again reminds nobody twice.
Schedule::command('onboarding:remind-newcomers')->dailyAt('08:30')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// In the local morning, so the reminder arrives at the start of the working day; a run again reminds nobody twice.
Schedule::command('recruitment:remind-requisitions')->dailyAt('08:20')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// The retention of candidates (design §6.9), at night: block whom the clock reached, erase whom the block kept enough.
// The day before, at the start of the working day; a run again reminds nobody twice.
Schedule::command('recruitment:remind-interviews')->dailyAt('08:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('recruitment:remind-offers')->dailyAt('08:05')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('recruitment:block-candidates')->dailyAt('03:05')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('recruitment:delete-candidates')->dailyAt('03:10')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('recruitment:remind-talent-pool')->dailyAt('10:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('engagement:close-expired')->hourly()->onOneServer()->withoutOverlapping();
// Every hour of Mexico's clock: an application opens at 00:00 of its first day there and closes at 00:00 after its last.
Schedule::command('surveys:open-due')->hourly()->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('surveys:close-expired')->hourly()->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// First thing in the local morning, so a pulse goes out at the start of the working day; a run again launches nothing twice.
Schedule::command('engagement:launch-pulses')->dailyAt('08:00')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
// Ten minutes later, and three days ahead of the run: the date of a heads-up is the day the launch command will find due.
Schedule::command('engagement:announce-pulses')->dailyAt('08:10')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Artisan::command('messaging:reconcile-unknown', function (ReconcileUnknown $reconcile): void {
    $this->info('Mensajes resueltos: '.$reconcile->handle());
})->purpose('Settle as used the WhatsApp messages that stayed unknown for a day with no status from Meta');

Schedule::command('messaging:reconcile-unknown')->hourly()->onOneServer()->withoutOverlapping();
Artisan::command('messaging:replay-orphans', function (ReplayOrphanEvents $replay): void {
    $this->info('Estados aplicados: '.$replay->handle());
})->purpose('Apply the WhatsApp statuses that arrived before their message had its id, and drop the ones that stayed alone for an hour');

Schedule::command('messaging:replay-orphans')->everyMinute()->onOneServer()->withoutOverlapping();

Artisan::command('messaging:watch-failures', function (WatchFailures $watch): void {
    $this->info($watch->handle() ? 'WhatsApp en pausa: demasiados bloqueos.' : 'Sin cambios.');
})->purpose('Pause every WhatsApp send when blocks and spam reports reach the threshold of the window; only messaging:resume lifts it');

Schedule::command('messaging:watch-failures')->everyFiveMinutes()->onOneServer()->withoutOverlapping();

Artisan::command('messaging:purge', function (PurgeMessaging $purge): void {
    $deleted = $purge->handle();

    $this->info("Mensajes borrados: {$deleted['deliveries']}; eventos de proveedor borrados: {$deleted['webhook_events']}");
})->purpose('Delete the WhatsApp and mail messages older than the retention, with their history, and the provider events past their window');

// After the day's mail and the nightly holds, in the quiet of the display time.
Schedule::command('messaging:purge')->dailyAt('03:25')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();

// Exit 1 when the disk kept the files of a conversation: it stays whole for the next night, and schedule.command_failed says so.
Artisan::command('conversations:purge', function (PurgeConversations $purge): int {
    $purged = $purge->handle();

    $this->info("Conversaciones borradas: {$purged['conversations']}; mensajes: {$purged['messages']}; sin borrar por sus archivos: {$purged['kept']}");

    return $purged['kept'] === 0 ? 0 : 1;
})->purpose('Delete the demo conversations whose last message is past the retention, with their messages and files; the STOP stays');

Schedule::command('conversations:purge')->dailyAt('03:35')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();

Artisan::command('organization:send-signup-digests', function (SendSignupDigests $sendDigests): void {
    $this->info('Resúmenes enviados: '.$sendDigests->handle());
})->purpose('Email whoever manages the organization the requests that came by a signup link in the last day');

Schedule::command('organization:send-signup-digests')->dailyAt('08:45')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();

Artisan::command('organization:purge-signup-requests', function (PurgeSignupRequests $purge): void {
    $this->info('Solicitudes de alta borradas: '.$purge->handle());
})->purpose('Erase the signup requests RH decided 30 days ago or more; each company\'s audit trail keeps how many');

Schedule::command('organization:purge-signup-requests')->dailyAt('03:55')->timezone(config()->string('app.display_timezone'))->onOneServer()->withoutOverlapping();
Schedule::command('announcements:refresh')->everyMinute()->onOneServer()->withoutOverlapping();

// A data request of a person (ARCO): by hand, with the phone asked for on a hidden prompt so it stays out of the terminal history.
Artisan::command('messaging:forget', function (ForgetRecipient $forget): int {
    $answer = $this->secret('Teléfono de la persona');
    $phone = PhoneNumber::e164(is_string($answer) ? $answer : null);

    if ($phone === null) {
        $this->error('Ese teléfono no es válido.');

        return Command::FAILURE;
    }

    $this->info('Mensajes borrados: '.$forget->handle($phone));

    return Command::SUCCESS;
})->purpose('Delete every message written to a phone, in every company (ARCO); the opt-out stays');

// By hand, after looking at why it paused: closes the open pause and sends nothing by itself.
Artisan::command('messaging:resume', function (ResumeWhatsApp $resume): void {
    $closed = $resume->handle();

    $this->info($closed > 0 ? 'Pausa cerrada: WhatsApp vuelve a enviar.' : 'No había ninguna pausa abierta.');
})->purpose('Close the open pause of WhatsApp (after checking why it paused); nothing unsent is resent');
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('schedule:heartbeat')->everyFiveMinutes();
// DB-IP publishes at the start of each month. On every server: each reads its own copy.
Schedule::command('geoip:update')->monthlyOn(5, '06:00');
Schedule::command('queue:prune-batches')->daily();
// The notices of the portal and to candidates that went by WhatsApp: a month later their message ended long ago.
Schedule::command('model:prune', ['--model' => [App\Modules\WorkerAccess\Models\SentNotice::class, App\Modules\Recruitment\Models\SentCandidateNotice::class]])->daily()->onOneServer();
// A week, as long as Horizon keeps them (horizon.trim.failed): a failure is still there to read after a weekend.
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily();
