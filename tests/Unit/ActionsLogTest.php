<?php

declare(strict_types=1);

/**
 * Actions that may skip their own log line, each with its reason. Anything else that lives in an Actions namespace
 * changes state and must write a `module.action_past` log line.
 */
const ACTIONS_WITHOUT_OWN_LOG = [
    // Read-only: they change nothing.
    'app/Modules/Demos/Actions/ListDemoRequests.php' => 'reads a paginated list',
    'app/Modules/Conversations/Actions/ListConversations.php' => 'reads a paginated list and counts',
    'app/Modules/Billing/Actions/ListAccounts.php' => 'reads a paginated list and counts',
    'app/Modules/Billing/Actions/ListAccountCompanies.php' => 'reads a paginated list',
    'app/Modules/Billing/Actions/SummarizeAccount.php' => 'adds up what the account pays',
    'app/Modules/Billing/Actions/ListAccountCharges.php' => 'reads a paginated list',
    'app/Modules/Billing/Actions/PreviewSubscription.php' => 'prices a plan without saving it',
    'app/Modules/Billing/Actions/SearchLinkableCompanies.php' => 'reads the options of a field',
    'app/Modules/Billing/Actions/BuildStatement.php' => 'works out the lines of a month without writing; GenerateStatement logs the draft',
    'app/Modules/Billing/Actions/DescribeStatement.php' => 'reads a statement for its page and its print view',
    'app/Modules/Billing/Actions/ListAccountStatements.php' => 'reads a paginated list',
    'app/Modules/Billing/Actions/ListAccountPayments.php' => 'reads a paginated list',
    'app/Modules/Billing/Actions/ListOpenStatements.php' => 'reads the options of a field',
    'app/Modules/Billing/Actions/SummarizeReceivable.php' => 'adds up what the account owes',
    'app/Modules/Billing/Actions/ListAccountTransfers.php' => 'reads a paginated list',
    'app/Modules/Billing/Actions/SearchAccounts.php' => 'reads the options of a field',
    'app/Modules/Billing/Actions/DescribeCatalog.php' => 'reads the catalog in force and a paginated list of negotiated prices',
    'app/Modules/Billing/Actions/SummarizeAccountYear.php' => 'reads what an account was billed and paid in the year and how late it pays',
    'app/Modules/Billing/Actions/PreviewTransfer.php' => 'works out what a move would do without writing; TransferCompany logs the move',
    'app/Modules/Compensation/Actions/CountBenefits.php' => 'counts',
    'app/Modules/Compensation/Actions/ListBenefits.php' => 'reads a paginated list',
    'app/Modules/Compensation/Actions/ListSalaryOverrides.php' => 'reads a paginated list',
    'app/Modules/Compensation/Actions/ListReportShares.php' => 'reads a paginated list',
    'app/Modules/Compensation/Actions/ListScenarios.php' => 'reads a paginated list and counts',
    'app/Modules/Compensation/Actions/ListTabulator.php' => 'reads a paginated list',
    'app/Modules/Organization/Actions/CountEmployees.php' => 'counts',
    'app/Modules/Organization/Actions/ListEmployees.php' => 'reads a paginated list',
    'app/Modules/Organization/Actions/PlanEmployeeImport.php' => 'checks the rows without writing; ImportEmployees logs the import',
    'app/Modules/Leave/Actions/PlanOpeningBalances.php' => 'checks the rows without writing; ImportOpeningBalances logs the import',
    'app/Modules/Tenancy/Actions/ListTenants.php' => 'reads a paginated list',
    'app/Modules/Tenancy/Actions/ListUserTenants.php' => 'reads a list',
    'app/Modules/Tenancy/Actions/ListWorkCenters.php' => 'reads a paginated list',
    'app/Modules/Attendance/Actions/BuildAuthorityReport.php' => 'reads the report; AuditReport logs every view and download',
    'app/Modules/Campaigns/Actions/OpenSurvey.php' => 'reads the link; SubmitSurvey logs what changes',
    'app/Modules/Engagement/Actions/OpenInvitation.php' => 'reads the link; SubmitResponse logs what changes',
    'app/Modules/Disclosure/Actions/OpenWorkersPage.php' => 'reads the link of the public page; by design nothing is recorded of who opens it (criterio C-55)',
    'app/Modules/Complaints/Actions/OpenFollowUp.php' => 'reads the case a reference and a key open; the actions that change it log (without the case, by design)',
    'app/Modules/Complaints/Actions/OpenChannel.php' => 'reads the channel by its code; each action on a complaint logs what changes',
    'app/Modules/FirstSteps/Actions/BuildFirstSteps.php' => 'reads the steps of a company; changes nothing',
    'app/Modules/Demos/Actions/ReadDoorState.php' => 'reads the door of the demo room; opening, closing and admitting log',
    'app/Modules/Telework/Actions/OpenPortal.php' => 'reads the portal of a person known by id; each action on it logs what changes',
    'app/Modules/Sso/Actions/OpenSsoSignIn.php' => 'reads whether a company can use single sign-on now; the sign-in itself logs',
    'app/Modules/Sso/Actions/FindSsoCompany.php' => 'reads the company a work email belongs to; the sign-in itself logs',
    'app/Modules/Expenses/Actions/ReadInvoice.php' => 'reads an invoice before an expense is kept with it; keeps nothing, and CaptureExpense logs what it keeps',
    // Steps of a logged action: the action that calls them writes the line, with the counts.
    'app/Modules/Complaints/Actions/AssignComplaint.php' => 'at receipt the system assigns with no line (a line with the case would tie it to the hour it came); RouteUnassignedComplaints logs the assignments made by a person',
    'app/Modules/Campaigns/Actions/CloseExpiredCampaigns.php' => 'each close is logged by CloseCampaign',
    'app/Modules/Engagement/Actions/CloseExpiredSurveys.php' => 'each close is logged by CloseSurvey',
    'app/Modules/Surveys/Actions/CloseExpiredApplications.php' => 'each close is logged by CloseApplication',
    'app/Modules/Campaigns/Actions/QueueSurveyInvitations.php' => 'its callers (launch, resend, invite missing, replacements) log with the counts',
    'app/Modules/Engagement/Actions/QueueInvitations.php' => 'its callers (launch, remind) log with the counts',
    'app/Modules/Demos/Actions/StartDemoRun.php' => 'DemoRun::start logs demo.run_started (or the run it abandons); the jobs log each step and the end',
    'app/Modules/Tenancy/Actions/SendInvitationEmail.php' => 'only queues the email; InviteMember, InviteOwner and ResendInvitation log it',
    // The audit trail itself: every caller logs the same event beside it.
    'app/Actions/RecordAudit.php' => 'it is the audit trail; its callers log',
];

/** @return list<string> paths relative to the project root */
function actionFiles(): array
{
    $root = dirname(__DIR__, 2).'/';
    $files = [
        ...glob($root.'app/Modules/*/Actions/*.php') ?: [],
        ...glob($root.'app/Actions/*.php') ?: [],
        ...glob($root.'app/Actions/*/*.php') ?: [],
    ];

    return array_values(array_map(fn (string $file): string => substr($file, strlen($root)), $files));
}

it('has every allowed action still in place', function (): void {
    expect(actionFiles())->toContain(...array_keys(ACTIONS_WITHOUT_OWN_LOG));
});

it('makes every action that changes state write a log line', function (): void {
    $silent = array_values(array_filter(
        array_diff(actionFiles(), array_keys(ACTIONS_WITHOUT_OWN_LOG)),
        fn (string $file): bool => ! str_contains((string) file_get_contents(dirname(__DIR__, 2).'/'.$file), 'Log::'),
    ));

    expect($silent)->toBe([]);
});
