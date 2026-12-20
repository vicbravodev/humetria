<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;

/*
 * A form request validates before the controller runs: without its own authorize(), whoever may not act would get the
 * validation errors (a 422 that also tells a record exists) instead of the 403.
 */

it('refuses a viewer before validating what they sent', function (string $method, string $route, array $parameters): void {
    $tenant = Tenant::factory()->create();
    $this->actingAs(memberOf($tenant, TenantRole::Viewer))
        ->from('/')
        ->{$method}(route($route, [$tenant, ...$parameters]), [])
        ->assertForbidden()
        ->assertSessionHasNoErrors();
})->with([
    'add an employee' => ['post', 'tenant.employees.store', []],
    'edit an employee' => ['put', 'tenant.employees.update', ['employee' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'create a signup link' => ['post', 'tenant.employees.signup-links.store', []],
    'approve a signup request' => ['post', 'tenant.employees.signup-requests.approve', ['signupRequest' => '00000000-0000-4000-8000-000000000000']],
    'approve signup requests at once' => ['post', 'tenant.employees.signup-requests.approve-many', []],
    'reject signup requests at once' => ['post', 'tenant.employees.signup-requests.reject-many', []],
    'add a work center' => ['post', 'tenant.work-centers.store', []],
    'edit a work center' => ['put', 'tenant.work-centers.update', ['workCenter' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'invite a member' => ['post', 'tenant.members.invitations.store', []],
    'change a member\'s role' => ['put', 'tenant.members.update', ['member' => '4242']],
    'create a role' => ['post', 'tenant.roles.store', []],
    'edit a role' => ['put', 'tenant.roles.update', ['role' => '4242']],
    'give a person permissions besides their role' => ['put', 'tenant.members.permissions.update', ['member' => '4242']],
    'change the minimum per group' => ['put', 'tenant.privacy.update', []],
    'change the company\'s employer registration' => ['put', 'tenant.legal.update', []],
    'create an evaluation' => ['post', 'tenant.campaigns.store', []],
    'launch a Guía I campaign' => ['post', 'tenant.campaigns.trauma.store', []],
    'launch a campaign' => ['post', 'tenant.campaigns.launch', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'extend a campaign' => ['post', 'tenant.campaigns.extend', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'draw replacements' => ['post', 'tenant.campaigns.replacements', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'complete the report' => ['put', 'tenant.campaigns.report.update', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'share the report' => ['post', 'tenant.campaigns.shares.store', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'add an action to the Programa' => ['post', 'tenant.campaigns.program.actions.store', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'item' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'edit an action of the Programa' => ['put', 'tenant.campaigns.program.actions.update', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'action' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'record a step of an action' => ['post', 'tenant.campaigns.program.progress.store', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'action' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'cancel an action' => ['post', 'tenant.campaigns.program.actions.cancel', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'action' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'copy an action to other rows' => ['post', 'tenant.campaigns.program.actions.copy', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'action' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'add a row to the Programa' => ['post', 'tenant.campaigns.program.items.store', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'write the analysis of a row' => ['put', 'tenant.campaigns.program.items.analysis', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'item' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'record the follow-up evaluation of a row' => ['put', 'tenant.campaigns.program.items.follow-up', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'item' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'set who answers for the Programa' => ['put', 'tenant.campaigns.program.responsible', ['campaign' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'change the NOM-037 settings' => ['put', 'tenant.telework.settings.update', []],
    'change the channels' => ['put', 'tenant.channels.update', []],
    'change the notice topics' => ['put', 'tenant.channels.notices.update', []],
    'publish a NOM-037 document' => ['post', 'tenant.telework.documents.store', []],
    'record a NOM-037 training' => ['post', 'tenant.telework.trainings.store', []],
    'register a teleworker' => ['post', 'tenant.telework.teleworkers.store', ['workCenter' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'form a Comisión' => ['post', 'tenant.telework.committee.store', ['workCenter' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'assign a Comisión member' => ['post', 'tenant.telework.committee.members.store', ['workCenter' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'end a telework period' => ['post', 'tenant.telework.teleworkers.end', ['teleworker' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'verify an offline mark' => ['post', 'tenant.attendance.offline.verify', ['mark' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'mark an offline mark incorrect' => ['post', 'tenant.attendance.offline.reject', ['mark' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'verify the selected offline marks' => ['post', 'tenant.attendance.offline.verify-many', []],
    'decide days with overtime' => ['post', 'tenant.attendance.overtime.decide', []],
    'rename a QR screen' => ['patch', 'tenant.attendance.kiosks.update', ['kiosk' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'let the centers change their rules' => ['put', 'tenant.attendance.policy.centers', []],
    'set a center\'s own rules' => ['put', 'tenant.attendance.centers.rules', ['workCenter' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'hand over equipment' => ['post', 'tenant.telework.teleworkers.equipment.store', ['teleworker' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'record manual acknowledgements' => ['post', 'tenant.telework.documents.acknowledgements.store', ['document' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'change the Gastos settings' => ['put', 'tenant.expenses.settings.update', []],
    'turn Gastos on for a center' => ['put', 'tenant.expenses.centers.update', ['workCenter' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'set who approves for a person' => ['put', 'tenant.expenses.approvers.update', []],
    'take away who approves for a person' => ['post', 'tenant.expenses.approvers.remove', []],
    'add an expense category' => ['post', 'tenant.expenses.categories.store', []],
    'change an expense category' => ['put', 'tenant.expenses.categories.update', ['category' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'add an expense project' => ['post', 'tenant.expenses.projects.store', []],
    'change an expense project' => ['put', 'tenant.expenses.projects.update', ['project' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'add an expense policy' => ['post', 'tenant.expenses.policies.store', []],
    'change an expense policy' => ['put', 'tenant.expenses.policies.update', ['policy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'release an advance' => ['post', 'tenant.expenses.requests.release', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'reject an advance' => ['post', 'tenant.expenses.requests.reject', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'accept a receipt' => ['post', 'tenant.expenses.lines.accept', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'line' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'accept a receipt up to its cap' => ['post', 'tenant.expenses.lines.accept-up-to-cap', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'line' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'reject a receipt' => ['post', 'tenant.expenses.lines.reject', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'line' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'confirm the return of an advance' => ['post', 'tenant.expenses.requests.returned', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'mark a reimbursement paid' => ['post', 'tenant.expenses.requests.paid', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'resolve an overdue advance' => ['post', 'tenant.expenses.requests.overdue', ['expenseRequest' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'look an invoice up by its folio' => ['post', 'tenant.expenses.invoices.lookup', []],
    'change the recruitment settings' => ['patch', 'tenant.recruitment.settings.update', []],
    'change an email to the candidates' => ['put', 'tenant.recruitment.settings.emails.update', ['type' => 'received']],
    'add a rejection reason' => ['post', 'tenant.recruitment.settings.catalogs.store', ['catalog' => 'rejection-reasons']],
    'rename a source' => ['put', 'tenant.recruitment.settings.catalogs.update', ['catalog' => 'sources', 'entry' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'change the stages of a pipeline' => ['put', 'tenant.recruitment.settings.pipelines.update', ['template' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'change the careers page' => ['put', 'tenant.recruitment.settings.careers.update', []],
    'change the cover of the careers page' => ['post', 'tenant.recruitment.settings.careers.cover.store', []],
    'add a team photo to the careers page' => ['post', 'tenant.recruitment.settings.careers.photos.store', []],
    'show a center on the careers page' => ['post', 'tenant.recruitment.settings.careers.locations.store', []],
    'create a vacancy' => ['post', 'tenant.recruitment.vacancies.store', []],
    'change a vacancy' => ['put', 'tenant.recruitment.vacancies.update', ['vacancy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'close a vacancy' => ['post', 'tenant.recruitment.vacancies.close', ['vacancy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'decide a requisition' => ['post', 'tenant.recruitment.requisitions.decide', ['requisition' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'mark a hiring manager' => ['post', 'tenant.recruitment.settings.hiring-managers.store', []],
    'ask a manager to change a requisition' => ['post', 'tenant.recruitment.requisitions.changes', ['requisition' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'move applications on the board' => ['post', 'tenant.recruitment.applications.move', ['vacancy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'reject applications with a reason' => ['post', 'tenant.recruitment.applications.reject', ['vacancy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'add a candidate by hand' => ['post', 'tenant.recruitment.applications.store', ['vacancy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'change the kit of an interview stage' => ['put', 'tenant.recruitment.vacancies.kits.update', ['vacancy' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c', 'stage' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'schedule an interview' => ['post', 'tenant.recruitment.applications.interviews.store', ['application' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'move an interview' => ['put', 'tenant.recruitment.applications.interviews.update', ['interview' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'send a scorecard' => ['post', 'tenant.recruitment.applications.scorecards.store', ['interview' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'mark a candidate as an employee' => ['post', 'tenant.recruitment.candidates.internal', ['candidate' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'make an offer' => ['post', 'tenant.recruitment.offers.store', ['application' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'make a new version of an offer' => ['post', 'tenant.recruitment.offers.revise', ['offer' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'approve an offer' => ['post', 'tenant.recruitment.offers.approve', ['offer' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'send an offer' => ['post', 'tenant.recruitment.offers.send', ['offer' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'withdraw an offer' => ['post', 'tenant.recruitment.offers.withdraw', ['offer' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'record the answer to an offer' => ['post', 'tenant.recruitment.offers.answer', ['offer' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'hire a candidate' => ['post', 'tenant.recruitment.hires.store', ['application' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'answer an ARCO request of a candidate' => ['post', 'tenant.recruitment.privacy.answer', ['request' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'record the delivery of an ARCO answer by other means' => ['post', 'tenant.recruitment.privacy.deliver', ['request' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'send again the answer to an ARCO request' => ['post', 'tenant.recruitment.privacy.resend', ['request' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
]);

it('answers 404 to whoever is not on the staff before a console request validates', function (string $method, string $route): void {
    $this->actingAs(User::factory()->create())
        ->from('/')
        ->{$method}(route($route), [])
        ->assertNotFound()
        ->assertSessionHasNoErrors();
})->with([
    'prepare the demo' => ['post', 'demo-room.prepare'],
    'reset the demo' => ['post', 'demo-room.reset'],
    'open the demo door' => ['post', 'demo-room.door.open'],
    'close the demo door' => ['delete', 'demo-room.door.close'],
    'issue the demo screen link' => ['post', 'demo-room.kiosk.reissue'],
]);
