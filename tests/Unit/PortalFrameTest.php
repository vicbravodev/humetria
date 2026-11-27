<?php

declare(strict_types=1);

/*
 * The person's portal (`/me/{slug}`) has one frame (docs/design-system/design-system.md, «Portal de la persona
 * trabajadora»): `WorkerFrame`, which wraps `PersonFrame`. A page renders it once, whatever its data: a screen with
 * nothing to show is the same frame `centered`, never another frame.
 */

function portalPageSource(string $page): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/pages/'.$page.'.tsx');
}

it('renders the page of the portal in WorkerFrame once, in every state', function (string $page): void {
    $source = portalPageSource($page);

    expect(substr_count($source, '<WorkerFrame'))->toBe(1)
        ->and($source)->not->toMatch('#from \'@/components/[\w/-]*-shell\'#');
})->with([
    'disclosure/portal-policy',
    'leave/portal',
    'results/portal-support',
    'telework/portal-section',
    'telework/portal-checklist',
    'telework/portal-notices',
    'telework/portal-document',
    'engagement/portal-climate',
    'engagement/portal-feedback',
    'leave/portal-team',
    'leave/portal-statement',
    'organization/portal-team',
]);

it('keeps no frame of its own for the portal', function (string $frame): void {
    expect(dirname(__DIR__, 2).'/resources/js/components/'.$frame)->not->toBeFile();
})->with([
    'telework/portal/portal-shell.tsx',
    'engagement/portal/portal-shell.tsx',
    'leave/portal-shell.tsx',
    'organization/portal-shell.tsx',
    'disclosure/person-shell.tsx',
]);
