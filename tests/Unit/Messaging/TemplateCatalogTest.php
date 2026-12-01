<?php

declare(strict_types=1);

use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Data\NoticeTemplate;
use App\Modules\Messaging\Support\AuthenticationTemplate;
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
]);

it('says whether a notice is enabled', function (): void {
    config(['whatsapp.templates.enabled' => []]);

    expect(resolve(TemplateCatalog::class)->notice('leave_decision_v1')->enabled)->toBeFalse();
});

it('gives every notice of the portal a topic', function (): void {
    $catalog = resolve(TemplateCatalog::class);
    $withTopic = array_filter(
        resolve(TemplateRegistry::class)->all(),
        fn (TemplateDefinition|AuthenticationTemplate $template): bool => $template instanceof TemplateDefinition && $template->topic !== null,
    );

    expect(array_keys($withTopic))->toHaveCount(17);

    foreach (array_keys($withTopic) as $key) {
        expect($catalog->notice($key)->topic)->toBeInstanceOf(NoticeTopic::class);
    }
});

it('leaves access and invitations out of the topics', function (string $key): void {
    expect(fn () => resolve(TemplateCatalog::class)->notice($key))->toThrow(InvalidArgumentException::class);
})->with(['worker_invite_v2', 'access_link_v1', 'key_registered_v1', 'proof_code_v1', 'survey_invite_v1', 'nope_v1']);
