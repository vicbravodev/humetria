<?php

declare(strict_types=1);

/*
 * Taking something away asks first, with the DS piece for it (docs/design-system/design-system.md, «Composición y
 * espacio › Formularios»: confirmar o destruir va en ConfirmDialog). These removed in one click, or with a dialog of
 * their own, until the audit of 2026-11-26.
 */

dataset('removals', [
    'passkeys/passkey-item.tsx',
    'telework/committee-members-table.tsx',
    'seating/position-people.tsx',
    'assistant/humi-history-list.tsx',
    'tenancy/tenant-logo-slot.tsx',
]);

it('asks with ConfirmDialog before taking something away', function (string $file): void {
    expect(file_get_contents(__DIR__.'/../../resources/js/components/'.$file))
        ->toBeString()
        ->toContain("from '@/components/humetria/confirm-dialog'")
        ->not->toContain("from '@/components/ui/dialog'");
})->with('removals');
