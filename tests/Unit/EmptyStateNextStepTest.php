<?php

declare(strict_types=1);

/*
 * An empty list says what comes next and gives the button to it (docs/design-system/design-system.md: «estados vacíos
 * con siguiente paso»; EmptyState's `action`). A list emptied by a filter offers «Quitar filtros». These had no action,
 * or rebuilt the empty state by hand, in the audit of 2026-11-26. An action that only someone who manages may take is
 * still written here, behind its permission.
 */

dataset('empty lists with a next step', [
    'pages/campaigns/index.tsx',
    'pages/interventions/index.tsx',
    'components/interventions/program-rows.tsx',
    'pages/disclosure/results.tsx',
    'pages/disclosure/dissemination.tsx',
    'components/campaigns/people-table.tsx',
    'pages/engagement/comments.tsx',
    'pages/engagement/managers.tsx',
    'pages/engagement/commitments.tsx',
    'components/engagement/commitments/commitments-board.tsx',
    'components/complaints/handlers-table.tsx',
    'components/complaints/inbox-empty.tsx',
    'components/telework/training-list.tsx',
    'components/organization/employees-empty.tsx',
    'components/compensation/tabulator-empty.tsx',
    'components/compensation/overrides-empty.tsx',
    'components/leave/holidays-table.tsx',
    'components/tenancy/work-centers-empty.tsx',
    'components/billing/accounts-empty.tsx',
    'components/billing/account-companies-empty.tsx',
    'pages/tenancy/nom035-dossier.tsx',
    'pages/tenancy/users.tsx',
]);

it('gives every empty state of these lists its next step', function (string $file): void {
    $source = (string) file_get_contents(__DIR__.'/../../resources/js/'.$file);

    expect(substr_count($source, '<EmptyState'))->toBeGreaterThan(0)
        ->and(substr_count($source, 'action={'))->toBeGreaterThanOrEqual(substr_count($source, '<EmptyState'));
})->with('empty lists with a next step');

/*
 * An empty state of waiting or of something done, where whoever looks can do nothing (EmptyState.md, «La acción»): it
 * says what will fill it and goes without a button. Each one with its reason.
 */
dataset('empty states of waiting, without an action', [
    'components/leave/portal-balance.tsx' => ['components/leave/portal-balance.tsx', 'The person waits for their anniversary: the days are granted, not asked for.'],
    'components/leave/record-current.tsx' => ['components/leave/record-current.tsx', 'The first period comes with the anniversary or the initial balances, loaded from Saldos, not from the record.'],
    'components/leave/record-requests.tsx' => ['components/leave/record-requests.tsx', 'The person asks for their days from the portal; RH does not ask for them.'],
    'components/leave/summary-details.tsx' => ['components/leave/summary-details.tsx', 'Who is out today or this week: nothing to do about who is not.'],
    'components/seating/reports-table.tsx' => ['components/seating/reports-table.tsx', 'A report comes from the people\'s page when a seat breaks.'],
    'components/telework/notice-list.tsx' => ['components/telework/notice-list.tsx', 'A notice comes from the teleworker, from their portal.'],
    'components/telework/training-people.tsx' => ['components/telework/training-people.tsx', 'People reach the training once they are on the roll, which is another page.'],
    'components/telework/committee-panel.tsx' => ['components/telework/committee-panel.tsx', 'The Commission reviews after RH registers it; who cannot manage only waits.'],
    'pages/results/screenings.tsx' => ['pages/results/screenings.tsx', 'Someone appears only when they answer Guía I and need it.'],
    'pages/seating/index.tsx' => ['pages/seating/index.tsx', 'The centers in charge come from Centros; this list only reads them.'],
    'pages/telework/index.tsx' => ['pages/telework/index.tsx', 'The centers in charge come from Centros; this list only reads them.'],
    'pages/telework/queue.tsx' => ['pages/telework/queue.tsx', 'What waits comes from the teleworkers: nothing waits, so nothing to do.'],
    'pages/telework/reviews.tsx' => ['pages/telework/reviews.tsx', 'A checklist to review comes from the teleworker: all is up to date.'],
    'pages/engagement/portal-climate.tsx' => ['pages/engagement/portal-climate.tsx', 'The person reads the commitments the company makes; they do not write them.'],
    'components/disclosure/ack-empty.tsx' => ['components/disclosure/ack-empty.tsx', 'Who confirms does it from their link; nobody pending or nobody yet is waiting.'],
    'components/telework/ack-people-empty.tsx' => ['components/telework/ack-people-empty.tsx', 'Who acknowledges does it from their portal: the view waits for them.'],
    'components/compensation/benefits-empty.tsx' => ['components/compensation/benefits-empty.tsx', 'Nothing archived: archiving is done from a benefit, not from this empty view.'],
    'components/compensation/scenarios-empty.tsx' => ['components/compensation/scenarios-empty.tsx', 'Nothing archived: archiving is done from a scenario, not from this empty view.'],
    'pages/tenancy/plan.tsx' => ['pages/tenancy/plan.tsx', 'A plan is assigned by Humetría; the text carries the link to ask for one.'],
    'components/attendance/report-start.tsx' => ['components/attendance/report-start.tsx', 'The report waits for a center chosen in the toolbar right above it.'],
]);

it('keeps an empty state of waiting without a button, for its reason', function (string $file, string $reason): void {
    $source = (string) file_get_contents(__DIR__.'/../../resources/js/'.$file);

    expect($reason)->not->toBe('')
        ->and(substr_count($source, '<EmptyState'))->toBeGreaterThan(substr_count($source, 'action={'));
})->with('empty states of waiting, without an action');
