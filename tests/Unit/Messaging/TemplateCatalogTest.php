<?php

declare(strict_types=1);

use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Data\NoticeTemplate;
use App\Modules\Messaging\Support\AuthenticationTemplate;
use App\Modules\Messaging\Support\TemplateButton;
use App\Modules\Messaging\Support\TemplateDefinition;
use App\Modules\Messaging\Support\TemplateRegistry;
use App\Modules\Tenancy\Data\NoticeTopic;
use Tests\TestCase;

uses(TestCase::class);

mutates(TemplateRegistry::class);

/*
 * A template goes out by WhatsApp only when its name is in whatsapp.templates.enabled: the ones Meta approved ship in the list,
 * and WHATSAPP_TEMPLATES_ENABLED adds one Meta approves later without waiting for a deploy.
 */

it('enables an approved template by default, MARKETING ones included', function (string $key): void {
    expect(resolve(TemplateCatalog::class)->enabled($key))->toBeTrue();
})->with(['leave_decision_v1', 'trauma_invite_v1']);

it('leaves the proof code off: Meta does not have proof_code_v1 (2026-12-01), so the code goes by mail until it approves it', function (): void {
    expect(resolve(TemplateCatalog::class)->enabled('proof_code_v1'))->toBeFalse();
});

it('enables nothing with an empty list', function (): void {
    config(['whatsapp.templates.enabled' => []]);

    expect(resolve(TemplateCatalog::class)->enabled('leave_decision_v1'))->toBeFalse();
});

it('enables a registered template only once its name is in the list', function (): void {
    config(['whatsapp.templates.enabled' => ['leave_decision_v1']]);
    expect(resolve(TemplateCatalog::class)->enabled('leave_to_decide_v1'))->toBeFalse();

    config(['whatsapp.templates.enabled' => ['leave_decision_v1', 'leave_to_decide_v1']]);
    expect(resolve(TemplateCatalog::class)->enabled('leave_to_decide_v1'))->toBeTrue();
});

it('says no to a template it does not know, without throwing, even when the list names it', function (): void {
    expect(resolve(TemplateCatalog::class)->enabled('nope_v1'))->toBeFalse();

    config(['whatsapp.templates.enabled' => ['nope_v1']]);
    expect(resolve(TemplateCatalog::class)->enabled('nope_v1'))->toBeFalse();
});

/*
 * Each notice of the portal declares its topic and whether it is mandatory (the person cannot turn it off): the table
 * «Temas» of the design. Mandatory = no «Dejar de recibir» button, a legal deadline, or a boss has to decide.
 */

it('gives each notice of the portal its topic and whether it is mandatory', function (string $key, NoticeTopic $topic, bool $mandatory): void {
    $notice = resolve(TemplateCatalog::class)->notice($key);

    expect($notice)->toBeInstanceOf(NoticeTemplate::class)
        ->and($notice->key)->toBe($key)
        ->and($notice->topic)->toBe($topic)
        ->and($notice->mandatory)->toBe($mandatory)
        ->and($notice->enabled)->toBeTrue();
})->with([
    ['attendance_week_to_confirm_v1', NoticeTopic::Attendance, false],
    ['attendance_missing_exit_v1', NoticeTopic::Attendance, false],
    ['attendance_mark_corrected_v1', NoticeTopic::Attendance, false],
    ['attendance_correction_v1', NoticeTopic::Attendance, false],
    ['attendance_dispute_answered_v1', NoticeTopic::Attendance, true],
    ['leave_decision_v1', NoticeTopic::Leave, false],
    ['leave_days_granted_v1', NoticeTopic::Leave, false],
    ['leave_days_expiring_v1', NoticeTopic::Leave, false],
    ['leave_to_decide_v1', NoticeTopic::Approvals, true],
    ['policy_to_confirm_v1', NoticeTopic::Documents, true],
    ['seating_risks_v1', NoticeTopic::Documents, true],
    ['seating_questions_v1', NoticeTopic::Documents, true],
    ['telework_invite_v1', NoticeTopic::Documents, true],
    ['telework_reminder_v1', NoticeTopic::Documents, true],
    ['telework_answered_v1', NoticeTopic::Documents, true],
    ['engagement_feedback_v1', NoticeTopic::SurveyResults, false],
    ['support_waiting_v1', NoticeTopic::Wellbeing, true],
    ['expense_to_approve_v1', NoticeTopic::Approvals, true],
    ['expense_rejected_v1', NoticeTopic::Expenses, false],
    ['expense_advance_released_v1', NoticeTopic::Expenses, false],
    ['expense_approved_v1', NoticeTopic::Expenses, false],
    ['expense_paid_v1', NoticeTopic::Expenses, false],
    ['expense_settled_v1', NoticeTopic::Expenses, false],
    ['expense_receipt_rejected_v1', NoticeTopic::Expenses, false],
    ['expense_proof_due_v1', NoticeTopic::Expenses, false],
    ['expense_proof_overdue_v1', NoticeTopic::Expenses, true],
    ['expense_return_due_v1', NoticeTopic::Expenses, true],
    ['onboarding_documents_v1', NoticeTopic::Onboarding, true],
    ['onboarding_documents_reminder_v1', NoticeTopic::Onboarding, true],
    ['onboarding_document_rejected_v1', NoticeTopic::Onboarding, true],
    ['contract_to_acknowledge_v1', NoticeTopic::Onboarding, true],
    ['first_day_reminder_v1', NoticeTopic::Onboarding, true],
    // The candidate's own checkbox decides; the topic is not mandatory, the template carries the opt-out.
    ['application_update_v1', NoticeTopic::Recruitment, false],
    ['interview_scheduled_v1', NoticeTopic::Recruitment, false],
    ['interview_rescheduled_v1', NoticeTopic::Recruitment, false],
    ['interview_cancelled_v1', NoticeTopic::Recruitment, false],
    ['interview_reminder_v1', NoticeTopic::Recruitment, false],
    ['offer_sent_v1', NoticeTopic::Recruitment, false],
    ['offer_expiring_v1', NoticeTopic::Recruitment, false],
]);

it('keeps the notice of overtime reviewed in Asistencia, which the person may turn off, and lets it go out', function (): void {
    $notice = resolve(TemplateCatalog::class)->notice('attendance_overtime_v1');

    expect($notice->topic)->toBe(NoticeTopic::Attendance)
        ->and($notice->mandatory)->toBeFalse()
        ->and($notice->enabled)->toBeTrue();
});

it('says whether a notice is enabled', function (): void {
    config(['whatsapp.templates.enabled' => []]);

    expect(resolve(TemplateCatalog::class)->notice('leave_decision_v1')->enabled)->toBeFalse();
});

it('keeps the warning that the expenses to send are about to go in Gastos, which the person may turn off, and holds it until Meta approves it', function (): void {
    $notice = resolve(TemplateCatalog::class)->notice('expense_drafts_prune_v1');

    expect($notice->topic)->toBe(NoticeTopic::Expenses)
        ->and($notice->mandatory)->toBeFalse()
        ->and($notice->enabled)->toBeFalse();
});

it('gives every notice of the portal a topic', function (): void {
    $catalog = resolve(TemplateCatalog::class);
    $withTopic = array_filter(
        resolve(TemplateRegistry::class)->all(),
        fn (TemplateDefinition|AuthenticationTemplate $template): bool => $template instanceof TemplateDefinition && $template->topic !== null,
    );

    expect(array_keys($withTopic))->toHaveCount(42);

    foreach (array_keys($withTopic) as $key) {
        expect($catalog->notice($key)->topic)->toBeInstanceOf(NoticeTopic::class);
    }
});

it('makes mandatory every notice without the «Dejar de recibir» button: the person has no way to turn it off', function (): void {
    foreach (resolve(TemplateRegistry::class)->all() as $key => $template) {
        if ($template instanceof TemplateDefinition && $template->topic !== null && ! in_array(TemplateButton::OPT_OUT_LABEL, array_map(fn (TemplateButton $button): string => $button->text, $template->buttons), true)) {
            expect($template->mandatory)->toBeTrue($key);
        }
    }
});

it('leaves access and invitations out of the topics', function (string $key): void {
    expect(fn () => resolve(TemplateCatalog::class)->notice($key))->toThrow(InvalidArgumentException::class);
})->with(['worker_invite_v2', 'access_link_v1', 'key_registered_v1', 'proof_code_v1', 'survey_invite_v1', 'custom_survey_reminder_anonymous_v1', 'custom_survey_reminder_identified_v1', 'custom_survey_extended_v1', 'nope_v1']);
