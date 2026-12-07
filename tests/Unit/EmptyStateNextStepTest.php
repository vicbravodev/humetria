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
    'components/tenancy/users-list.tsx',
    'pages/telework/index.tsx',
    'pages/seating/index.tsx',
    'components/leave/record-current.tsx',
    'components/leave/record-requests.tsx',
    // A plan is assigned by Humetría: the next step is to write to ask for one, as a button and not a link in the text.
    'pages/tenancy/plan.tsx',
]);

/** How many actions a file gives its empty states: as a prop, or spread behind a permission. */
function emptyStateActions(string $source): int
{
    return substr_count($source, 'action={') + preg_match_all('/\{\s*action:/', $source);
}

it('gives every empty state of these lists its next step', function (string $file): void {
    $source = (string) file_get_contents(__DIR__.'/../../resources/js/'.$file);

    expect(substr_count($source, '<EmptyState'))->toBeGreaterThan(0)
        ->and(emptyStateActions($source))->toBeGreaterThanOrEqual(substr_count($source, '<EmptyState'));
})->with('empty lists with a next step');

/*
 * An empty state of waiting or of something done, where whoever looks can do nothing (EmptyState.md, «La acción»): it
 * says what will fill it and goes without a button. Each file says how many of its empty states are such, and why.
 */
const WAITING_EMPTY_STATES = [
    'components/conversations/conversations-empty.tsx' => [1, 'While WhatsApp is off in this deployment no conversation can start: nothing to do until it is on.'],
    'components/leave/portal-balance.tsx' => [1, 'The person waits for their anniversary: the days are granted, not asked for.'],
    'components/interventions/program-actions-empty.tsx' => [1, 'Whoever only reads the Programa waits for RH to record its actions; a filter and whoever manages have their way on.'],
    'components/leave/summary-details.tsx' => [1, 'Who is out today or this week: nothing to do about who is not.'],
    'components/leave/balances-empty.tsx' => [1, 'A view of the balances with nobody in it (no one owes days, no one prescribes): nothing to do about it.'],
    'components/seating/reports-table.tsx' => [1, 'A report comes from the people\'s page when a seat breaks.'],
    'components/seating/assessments-table.tsx' => [1, 'People to assess come from assigning them to a standing position, on the page of each position.'],
    'components/telework/notice-list.tsx' => [1, 'A notice comes from the teleworker, from their portal.'],
    'components/telework/training-people.tsx' => [1, 'People reach the training once they are on the roll, which is another page.'],
    'components/telework/committee-panel.tsx' => [1, 'The Commission reviews after RH registers it; who cannot manage only waits.'],
    'components/telework/ack-people-empty.tsx' => [1, 'Who acknowledges does it from their portal: the view waits for them.'],
    'components/disclosure/ack-empty.tsx' => [2, 'Who confirms does it from their link: nobody pending or nobody yet. Nobody to ask leads to Empleados.'],
    'components/compensation/benefits-empty.tsx' => [1, 'Nothing archived: archiving is done from a benefit, not from this empty view.'],
    'components/compensation/scenarios-empty.tsx' => [1, 'Nothing archived: archiving is done from a scenario, not from this empty view.'],
    'components/attendance/report-start.tsx' => [1, 'The report waits for a center chosen in the toolbar right above it.'],
    'components/attendance/overtime-empty.tsx' => [2, 'A day with overtime comes from the marks and waits for RH\'s decision: nothing pending, or nothing decided yet. Nobody asking leads to the policy, a search has its way out.'],
    'components/attendance/center-visitors.tsx' => [1, 'Who visits marks from their own phone at this center (criterio 4.2): nobody has today, nothing to do about it.'],
    'components/demos/demo-requests-empty.tsx' => [1, 'No request at all yet: requests come from the landing, not from the console. A search or a state has its way out.'],
    'components/seating/position-people.tsx' => [1, 'The form that assigns a person sits right above the empty list, in view.'],
    'pages/results/screenings.tsx' => [1, 'Someone appears only when they answer Guía I and need it.'],
    'pages/telework/queue.tsx' => [1, 'What waits comes from the teleworkers: nothing waits, so nothing to do.'],
    'pages/telework/reviews.tsx' => [1, 'A checklist to review comes from the teleworker: all is up to date.'],
    'pages/engagement/portal-climate.tsx' => [1, 'The person reads the commitments the company makes; they do not write them.'],
    'components/surveys/results/results-waiting.tsx' => [2, 'Results open by themselves: an anonymous application when it closes, an identified one once launched.'],
    'components/surveys/results/pool-empty.tsx' => [2, 'The picker of field and value sits right above the empty sum; with a value, its applications have no results yet.'],
    'components/tenancy/pending-table.tsx' => [1, 'What waits for the person comes from the other people and the tools: nothing to resolve, so nothing to do.'],
    'components/onboarding/onboarding-empty.tsx' => [1, 'A file opens by itself when a person is hired or added to a center, and fills from the person\'s portal: a tab waits for them. A search has its way out.'],
    'components/recruitment/hiring-candidate-empty.tsx' => [2, 'The manager who hires waits for RH to bring the candidate\'s CV and answers, or the interview: nothing to do from their portal.'],
    'components/recruitment/offer-empty.tsx' => [1, 'An offer is made from a candidate\'s page and its answer comes from the candidate: a tab waits for them. A search has its way out.'],
    'components/recruitment/privacy-blocked.tsx' => [1, 'A candidate is blocked by their retention period ending, never by hand: nothing to do while nobody is.'],
    'components/recruitment/requisitions-empty.tsx' => [1, 'A requisition comes from a manager, from their portal: a tab waits for them. A search has its way out.'],
    'pages/recruitment/portal/internal-vacancies.tsx' => [1, 'The person reads the internal vacancies RH opens; they do not open them.'],
];

it('leads an inbox emptied by its state back to every request', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/demos/demo-requests-empty.tsx'))
        ->toContain('Ver todas');
});

it('leads an empty view of Accesos to whom it can still invite', function (): void {
    // With nobody, to Empleados; with no key or no invitation waiting, to «Sin invitar». All with a key or an invitation is done.
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/worker-access/access-table.tsx'))
        ->toContain('Ir a Empleados')
        ->toContain('Ver «Sin invitar»');
});

it('keeps an empty state of waiting without a button, for its reason', function (string $file): void {
    $source = (string) file_get_contents(__DIR__.'/../../resources/js/'.$file);
    [$waiting] = WAITING_EMPTY_STATES[$file];

    expect(substr_count($source, '<EmptyState') - emptyStateActions($source))->toBe($waiting);
})->with(array_keys(WAITING_EMPTY_STATES));

it('gives every empty state of the app its next step, or names it as one of waiting', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $missing = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen($root) + 1);
        $source = (string) file_get_contents((string) $file);

        if ($path === 'components/humetria/empty-state.tsx' || ! str_contains($source, '<EmptyState')) {
            continue;
        }

        if (! array_key_exists($path, WAITING_EMPTY_STATES) && emptyStateActions($source) < substr_count($source, '<EmptyState')) {
            $missing[] = $path;
        }
    }

    sort($missing);

    expect($missing)->toBe([]);
});
