<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\MailBag;

/**
 * Every email a module sends is either counted against the company's campaign quota or is essential (access, recovery,
 * security, accidents) and free: the notification says which, so a new one cannot be left uncounted by accident.
 */
it('makes every notification of every module declare its mail bag', function (): void {
    $classes = [];
    foreach (glob(__DIR__.'/../../app/Modules/*/Notifications/*.php') ?: [] as $file) {
        $classes[] = 'App\\Modules\\'.basename(dirname($file, 2)).'\\Notifications\\'.basename($file, '.php');
    }

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        expect(is_subclass_of($class, MailBag::class))->toBeTrue("{$class} must implement MailBag");
    }
});

it('puts the emails that carry access, recovery, security or an accident in the free bag', function (): void {
<<<<<<< HEAD
    $essential = ['InvitationEmail', 'PortalInvitation', 'AccidentReported', 'NextAmountNotice', 'EligibilityLostNotice', 'OverdueBalanceNotice', 'SensitiveMentions', 'RequestEscalated', 'RequestDecided', 'RequestToDecide', 'RequestCancelled', 'RequestWithdrawn', 'OwnerReplaced', 'CompanyRestricted', 'CompanyReactivated', 'TrialExtended', 'AccessEnding', 'ToolsChanged', 'DemoRequested', 'ComplaintReceived', 'DailyCapReached', 'AccessLinkRequested', 'KeyRegistered', 'AppPhoneRegistered', 'KeyDisowned', 'WorkerInvitation', 'ProofCode', 'WeekDisputedAlert', 'PortalNoticeMessage', 'CorrectionAnswered', 'MarkCorrectedNotice', 'DisputeAnswered', 'MissingExit', 'WeekToConfirm', 'DaysGranted', 'DaysExpiring',
=======
    $essential = ['InvitationEmail', 'PortalInvitation', 'AccidentReported', 'NextAmountNotice', 'EligibilityLostNotice', 'OverdueBalanceNotice', 'SensitiveMentions', 'RequestEscalated', 'RequestDecided', 'RequestToDecide', 'RequestCancelled', 'RequestWithdrawn', 'OwnerReplaced', 'CompanyRestricted', 'CompanyReactivated', 'TrialExtended', 'AccessEnding', 'ToolsChanged', 'DemoRequested', 'ComplaintReceived', 'DailyCapReached', 'AccessLinkRequested', 'KeyRegistered', 'KeyDisowned', 'WorkerInvitation', 'ProofCode', 'WeekDisputedAlert', 'PortalNoticeMessage', 'CorrectionAnswered', 'OvertimeAnswered', 'MarkCorrectedNotice', 'DisputeAnswered', 'MissingExit', 'WeekToConfirm', 'DaysGranted', 'DaysExpiring', 'StatementReady',
>>>>>>> origin/main
        // Reclutamiento: links, the privacy notice and legal answers, appointments and decisions on a person's own process.
        'CandidateLink', 'AddedToProcess', 'ApplicationReceived', 'DataRequestReceived', 'DataRequestAnswered', 'OfferSent', 'InterviewScheduled', 'InterviewCancelled', 'InterviewReminder', 'OfferExpiring',
        'RequisitionRequested', 'RequisitionDecided', 'ApplicationRejected', 'StageChanged', 'TalentPoolRenewal', 'CandidateNoticeMessage',
        // Ingreso: what a new person must hand in, hand in again, or acknowledge, to join.
        'OnboardingDocumentsRequested', 'DocumentRejected', 'ContractAcknowledgementRequested', 'OnboardingDocumentsReminder', 'FirstDayReminder',
        // Gastos: what a person or accounting must answer, and what was decided on a person's own expenses.
        'ExpenseToApprove', 'ExpenseToRelease', 'ExpenseDecided', 'ExpenseReceiptRejected', 'ExpenseProofReminder', 'ExpenseOverdueAlert', 'ExpenseNeedsOwner',
        // Marca: the link that confirms the address a company's replies go to (security: nobody else's address is used).
        'ConfirmReplyToEmail',
        // Canales: the owner learns WhatsApp is paused until they accept the new consent words.
        'WhatsAppConsentChanged',
        // Conversaciones: the staff learns someone who asked for a demo wrote, to answer before they cool off.
        'NewConversationMessage'];

    foreach (glob(__DIR__.'/../../app/Modules/*/Notifications/*.php') ?: [] as $file) {
        $name = basename($file, '.php');
        $source = (string) file_get_contents($file);
        $bag = in_array($name, $essential, true) ? 'ESSENTIAL' : 'CAMPAIGN';

        expect($source)->toContain("return MailBag::{$bag};");
    }
});
