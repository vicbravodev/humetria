<?php

declare(strict_types=1);

use App\Modules\Attendance\Jobs\SendCorrectionAnswer;
use App\Modules\Attendance\Jobs\SendDisputeAnswer;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Jobs\SendMissingExit;
use App\Modules\Attendance\Jobs\SendOvertimeAnswer;
use App\Modules\Attendance\Jobs\SendWeekToConfirm;
use App\Modules\Disclosure\Jobs\SendPolicyReminder;
use App\Modules\Engagement\Jobs\SendFeedbackPublished;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseNeedsOwner;
use App\Modules\Expenses\Jobs\ExpenseOverdueAlert;
use App\Modules\Expenses\Jobs\ExpenseProofReminder;
use App\Modules\Expenses\Jobs\ExpenseReceiptRejected;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Leave\Jobs\SendDaysExpiring;
use App\Modules\Leave\Jobs\SendDaysGranted;
use App\Modules\Results\Jobs\SendReferralReminder;
use App\Modules\Results\Jobs\SendSupportNotice;
use App\Modules\Seating\Jobs\SendRisksToConfirm;
use App\Modules\Seating\Jobs\SendStandingQuestions;
use App\Modules\Telework\Jobs\SendAccidentAlert;
use App\Modules\Telework\Jobs\SendNoticeAnswer;
use App\Modules\Telework\Jobs\SendPortalInvitation;
use App\Modules\Telework\Jobs\SendPortalReminder;
use App\Modules\WorkerAccess\Jobs\SendWorkerInvitation;

/**
 * A job that sends one email, after reading what it says from the database, can run again: a mail server that hiccups
 * gets two more chances, a minute and five minutes later, before the job fails for good (and queue.job_failed is logged).
 */
it('retries a job that sends one email', function (string $job): void {
    $instance = (new ReflectionClass($job))->newInstanceWithoutConstructor();

    expect($instance->tries)->toBe(3)
        ->and($instance->backoff)->toBe([60, 300]);
})->with([
    SendWorkerInvitation::class,
    SendAccidentAlert::class,
    SendCorrectionAnswer::class,
    SendOvertimeAnswer::class,
    SendMarkCorrected::class,
    SendDisputeAnswer::class,
    SendMissingExit::class,
    SendWeekToConfirm::class,
    SendDaysGranted::class,
    SendDaysExpiring::class,
    SendNoticeAnswer::class,
    SendPortalInvitation::class,
    SendPortalReminder::class,
    SendPolicyReminder::class,
    SendReferralReminder::class,
    SendSupportNotice::class,
    SendRisksToConfirm::class,
    SendStandingQuestions::class,
    ExpenseToApprove::class,
    ExpenseToAccounting::class,
    ExpenseDecided::class,
    ExpenseReceiptRejected::class,
    ExpenseProofReminder::class,
    ExpenseOverdueAlert::class,
    ExpenseNeedsOwner::class,
    App\Modules\Expenses\Jobs\ExpenseDraftsPruneWarning::class,
    App\Modules\Expenses\Jobs\ExpenseDraftsOnLeave::class,
    App\Modules\Onboarding\Jobs\SendDocumentsReminder::class,
    App\Modules\Onboarding\Jobs\SendFirstDayReminder::class,
    App\Modules\Onboarding\Jobs\SendOnboardingDocuments::class,
    App\Modules\Recruitment\Jobs\ApplicationReceived::class,
    App\Modules\Recruitment\Jobs\DataRequestReceived::class,
    App\Modules\Recruitment\Jobs\RemindRequisition::class,
    App\Modules\Recruitment\Jobs\RequisitionDecided::class,
    App\Modules\Recruitment\Jobs\RequisitionRequested::class,
    App\Modules\Recruitment\Jobs\SendCandidateLink::class,
    App\Modules\Recruitment\Jobs\SendDataRequestAnswer::class,
    App\Modules\Recruitment\Jobs\SendInterviewCancellation::class,
    App\Modules\Recruitment\Jobs\SendInterviewInvitation::class,
    App\Modules\Recruitment\Jobs\SendInterviewReminder::class,
    App\Modules\Recruitment\Jobs\SendOfferEmail::class,
    App\Modules\Recruitment\Jobs\SendOfferExpiring::class,
    App\Modules\Recruitment\Jobs\SendPrivacyNotice::class,
    App\Modules\Recruitment\Jobs\SendRejection::class,
    App\Modules\Recruitment\Jobs\SendStageChanged::class,
    App\Modules\Recruitment\Jobs\SendTalentPoolRenewal::class,
]);

/**
 * Not this one: a batch (SendFeedbackPublished) would send again, by mail or a paid WhatsApp, to everyone before the one that failed.
 */
it('runs once a job that a retry would not repeat safely', function (string $job): void {
    expect(property_exists($job, 'tries'))->toBeFalse()
        ->and(property_exists($job, 'backoff'))->toBeFalse();
})->with([
    SendFeedbackPublished::class,
]);

/**
 * Every queued notification found under a Notifications folder, so a new one is covered the day it is written.
 *
 * @return list<class-string>
 */
function queuedNotifications(): array
{
    $root = dirname(__DIR__, 2);
    $files = [...glob($root.'/app/Notifications/*.php') ?: [], ...glob($root.'/app/Modules/*/Notifications/*.php') ?: []];
    $classes = [];

    foreach ($files as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($file, strlen($root.'/app/')));

        if (class_exists($class) && is_subclass_of($class, Illuminate\Contracts\Queue\ShouldQueue::class)) {
            $classes[] = $class;
        }
    }

    return $classes;
}

/**
 * A queued notification is one email to one person (the owner's invitation, a password reset, a digest): a mail server that
 * hiccups gets two more chances, a minute and five minutes later, like the jobs above. Each channel is its own job, so a retry
 * repeats only the mail that failed.
 */
it('retries a queued notification', function (string $notification): void {
    $instance = (new ReflectionClass($notification))->newInstanceWithoutConstructor();
    $backoff = method_exists($instance, 'backoff') ? $instance->backoff() : ($instance->backoff ?? null);

    expect($instance->tries ?? null)->toBe(3)
        ->and($backoff)->toBe([60, 300]);
})->with(queuedNotifications());

it('finds the queued notifications', function (): void {
    expect(queuedNotifications())->toContain(
        App\Notifications\ResetPasswordNotification::class,
        App\Notifications\VerifyEmailNotification::class,
        App\Modules\Tenancy\Notifications\InvitationEmail::class,
        App\Modules\Demos\Notifications\DemoRequested::class,
    );
});
