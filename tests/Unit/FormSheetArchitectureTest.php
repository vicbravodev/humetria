<?php

declare(strict_types=1);

/*
 * Adding or editing a record with several fields, with a list behind it, opens in the side panel (FormSheet), never in
 * a centered dialog: docs/design-system/componentes/Sheet.md. These forms already moved; none goes back to a dialog.
 */

dataset('record forms', [
    'organization/employee-sheet.tsx',
    'compensation/compensation-sheet.tsx',
    'interventions/action-sheet.tsx',
    'tenancy/work-center-dialog.tsx',
    'tenancy/create-work-center-dialog.tsx',
    'leave/holiday-dialog.tsx',
    'leave/type-dialog.tsx',
    'engagement/commitments/commitment-dialog.tsx',
    'engagement/pulse/create-pulse-button.tsx',
    'engagement/pulse/schedule-dialog.tsx',
    'telework/add-workplace-dialog.tsx',
    'telework/equipment-dialog.tsx',
    'telework/training-dialog.tsx',
    'telework/join-roster-dialog.tsx',
    'interventions/add-row-dialog.tsx',
    'attendance/schedule-dialog.tsx',
    'leave/record-leave-form.tsx',
    'billing/account-dialog.tsx',
    'billing/add-charge-dialog.tsx',
    'billing/subscription-dialog.tsx',
    'billing/transfer-company-dialog.tsx',
    'tenancy/create-tenant-dialog.tsx',
    'tenancy/edit-tenant-dialog.tsx',
    'tenancy/tenant-logo-dialog.tsx',
    'complaints/designate-dialog.tsx',
    'interventions/progress-dialog.tsx',
    'interventions/follow-up-dialog.tsx',
    'disclosure/record-dialog.tsx',
    'disclosure/signatures-dialog.tsx',
    'disclosure/paper-dialog.tsx',
    'results/report-details-dialog.tsx',
    'seating/seat-form.tsx',
    'seating/document-form.tsx',
    'seating/sector-form.tsx',
    'seating/measure-form.tsx',
    'seating/agreement-form.tsx',
    'seating/survey-launch-form.tsx',
    'telework/document-upload-form.tsx',
    'telework/end-telework-dialog.tsx',
    'telework/ack-paper-dialog.tsx',
    'complaints/channel-procedure.tsx',
    'telework/review-visit-dialog.tsx',
    'telework/review-remote-check-dialog.tsx',
]);

it('keeps the form of a record, or its button, in the side panel', function (string $file): void {
    $source = file_get_contents(__DIR__.'/../../resources/js/components/'.$file);

    expect($source)
        ->toBeString()
        ->toMatch("~@/components/(humetria/form-sheet|ui/sheet)'~")
        ->not->toContain('@/components/humetria/form-dialog')
        ->not->toContain('@/components/ui/dialog');
})->with('record forms');

it('opens a form with its preview beside it in the wide side panel', function (string $file): void {
    expect(file_get_contents(__DIR__.'/../../resources/js/components/'.$file))->toMatch('/<FormSheet\s+wide\b/');
})->with([
    'billing/subscription-dialog.tsx',
    'billing/transfer-company-dialog.tsx',
]);
