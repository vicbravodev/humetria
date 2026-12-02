<?php

declare(strict_types=1);

use App\Modules\Tenancy\Data\NoticeTopic;

/*
 * The topics a company (and, where allowed, the person) can turn off: the table «Temas» of the design.
 */

it('names every topic in Spanish and says whether the person may mute it', function (NoticeTopic $topic, string $value, string $label, bool $personMayMute): void {
    expect($topic->value)->toBe($value)
        ->and($topic->label())->toBe($label)
        ->and($topic->personMayMute())->toBe($personMayMute);
})->with([
    [NoticeTopic::Attendance, 'attendance', 'Asistencia', true],
    [NoticeTopic::Leave, 'leave', 'Vacaciones', true],
    [NoticeTopic::Expenses, 'expenses', 'Gastos', true],
    [NoticeTopic::Approvals, 'approvals', 'Le toca aprobar', false],
    [NoticeTopic::Documents, 'documents', 'Documentos y políticas', false],
    [NoticeTopic::SurveyResults, 'survey_results', 'Encuestas (resultados)', true],
    [NoticeTopic::Wellbeing, 'wellbeing', 'Bienestar', false],
    [NoticeTopic::Onboarding, 'onboarding', 'Nuevo ingreso', false],
    [NoticeTopic::Recruitment, 'recruitment', 'Reclutamiento (candidatos)', false],
    [NoticeTopic::SurveyInvitations, 'survey_invitations', 'Invitaciones a encuestas', false],
]);

it('has exactly the topics of the design', function (): void {
    expect(NoticeTopic::cases())->toHaveCount(10);
});
