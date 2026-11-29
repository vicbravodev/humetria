<?php

declare(strict_types=1);

use App\Modules\Attendance\Jobs\SendCorrectionAnswer;
use App\Modules\Attendance\Jobs\SendDisputeAnswer;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Jobs\SendMissingExit;
use App\Modules\Attendance\Jobs\SendWeekToConfirm;
use App\Modules\Disclosure\Jobs\SendPolicyReminder;
use App\Modules\Engagement\Jobs\MailFeedbackPublished;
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
    SendAccidentAlert::class,
    SendCorrectionAnswer::class,
    SendMarkCorrected::class,
    SendDisputeAnswer::class,
    SendMissingExit::class,
    SendWeekToConfirm::class,
    MailFeedbackPublished::class,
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
    App\Modules\Recruitment\Jobs\ApplicationReceived::class,
    App\Modules\Recruitment\Jobs\DataRequestReceived::class,
    App\Modules\Recruitment\Jobs\RemindRequisition::class,
    App\Modules\Recruitment\Jobs\RequisitionDecided::class,
    App\Modules\Recruitment\Jobs\RequisitionRequested::class,
    App\Modules\Recruitment\Jobs\SendCandidateLink::class,
    App\Modules\Recruitment\Jobs\SendDataRequestAnswer::class,
    App\Modules\Recruitment\Jobs\SendInterviewInvitation::class,
    App\Modules\Recruitment\Jobs\SendOfferEmail::class,
    App\Modules\Recruitment\Jobs\SendPrivacyNotice::class,
    App\Modules\Recruitment\Jobs\SendRejection::class,
    App\Modules\Recruitment\Jobs\SendStageChanged::class,
    App\Modules\Recruitment\Jobs\SendTalentPoolRenewal::class,
]);

/**
 * Not these. SendWorkerInvitation stores the link before mailing it, so a retry finds the link and skips the email; a batch
 * (SendFeedbackPublished) would send again, by mail or a paid WhatsApp, to everyone before the one that failed.
 */
it('runs once a job that a retry would not repeat safely', function (string $job): void {
    expect(property_exists($job, 'tries'))->toBeFalse()
        ->and(property_exists($job, 'backoff'))->toBeFalse();
})->with([
    SendWorkerInvitation::class,
    SendFeedbackPublished::class,
]);
