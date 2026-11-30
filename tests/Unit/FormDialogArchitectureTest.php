<?php

declare(strict_types=1);

/*
 * A short action of one or two fields on something that exists opens in FormDialog (docs/design-system/design-system.md,
 * «Composición y espacio › Formularios»), not in a dialog assembled by hand with its own footer, Cancelar and Spinner.
 */

dataset('short forms', [
    'tenancy/activate-tenant-dialog.tsx',
    'tenancy/invite-owner-dialog.tsx',
    'complaints/close-case-dialog.tsx',
    'complaints/share-case-dialog.tsx',
    'campaigns/replacements-dialog.tsx',
    'telework/review-ask-dialog.tsx',
    'telework/notice-review-dialog.tsx',
    'tenancy/humi-settings-dialog.tsx',
    'campaigns/extend-dialog.tsx',
    'results/share-dialog.tsx',
    'compensation/share-dialog.tsx',
    'leave/assignment-line.tsx',
]);

it('keeps a short form in FormDialog', function (string $file): void {
    expect(file_get_contents(__DIR__.'/../../resources/js/components/'.$file))
        ->toBeString()
        ->toContain("from '@/components/humetria/form-dialog'")
        ->not->toContain("from '@/components/ui/dialog'");
})->with('short forms');

// A dialog opened by its own button passes it as `trigger`: Radix gives the focus back to it on close, and a button that
// only sets `open` leaves a keyboard user at the top of the page.
it('opens a short form from its own button through the trigger of FormDialog', function (string $file): void {
    expect(file_get_contents(__DIR__.'/../../resources/js/components/'.$file))->toContain('trigger={');
})->with(['campaigns/extend-dialog.tsx', 'results/share-dialog.tsx', 'compensation/share-dialog.tsx']);
