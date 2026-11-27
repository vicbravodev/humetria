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
