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
    'worker-access/notices',
]);

it('keeps no frame of its own for the portal', function (string $frame): void {
    expect(dirname(__DIR__, 2).'/resources/js/components/'.$frame)->not->toBeFile();
})->with([
    'telework/portal/portal-shell.tsx',
    'engagement/portal/portal-shell.tsx',
    'leave/portal-shell.tsx',
    'organization/portal-shell.tsx',
    'disclosure/person-shell.tsx',
    'seating/portal-frame.tsx',
    'attendance/person-frame.tsx',
]);

/*
 * The Ley Silla screens of the portal render their frame from the component of each screen (a form wraps it), and say who
 * sees what they collect with WorkerFrame's `privacy`: in the header in place of «Mi portal», or at 16 px over a task
 * screen whose header carries «Atrás».
 */
it('renders each Ley Silla screen of the portal in WorkerFrame', function (string $screen): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/seating/'.$screen.'.tsx');

    expect(substr_count($source, '<WorkerFrame'))->toBe(1)
        ->and($source)->not->toContain('PersonFrame')
        ->and($source)->not->toContain('PortalFrame');
})->with([
    'portal-tasks',
    'portal-consent',
    'portal-questions',
    'portal-seat-report',
    'portal-acknowledgment',
    'portal-acknowledged',
    'portal-sent',
]);

it('says who sees what a screen of the portal collects at the portal\'s 16 px', function (): void {
    $frame = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/worker-frame.tsx');

    expect($frame)->toContain('data-test="portal-privacy"')
        ->and($frame)->not->toMatch('/data-test="portal-privacy"[^>]*text-sm/');
});

/*
 * Marcar and «Mi semana» are pages of the portal too: they render WorkerFrame from the component of each screen, whose header
 * carries the company alone (its logo and name, as the canvas draws it). Only the screens that open with no network keep OfflineFrame, which
 * has no Inertia in it, so it works in the shell of the installed app where there is no page of the server.
 */
it('renders each screen of Marcar and «Mi semana» in WorkerFrame', function (string $screen): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/attendance/'.$screen.'.tsx');

    expect(substr_count($source, '<WorkerFrame'))->toBe(1)
        ->and($source)->not->toContain('area=')
        ->and($source)->not->toContain('PersonFrame');
})->with(['punch-agreement', 'punch-ready', 'punch-progress', 'punch-done', 'punch-problem-view', 'week-screen']);

it('keeps the frame of Marcar with no network free of Inertia', function (): void {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/attendance/offline-frame.tsx'))
        ->not->toContain('@inertiajs/react');
});

/*
 * The installed app's status bar takes the page's own background (`theme-color` in app.blade.php), and iOS lays a soft blur
 * over the first pixels under it. A header with its own, lighter surface (`bg-card`) makes a two-tone band there that reads as
 * a blur over «Atrás» and the logo: the header takes the page's background, like the status bar, and keeps only its border.
 */
it('paints the portal header with the page background, the same as the status bar', function (): void {
    $frame = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/person-frame.tsx');

    preg_match('#<header className="([^"]*)"#', $frame, $header);

    expect($header[1] ?? '')->toContain('bg-background')
        ->and($header[1] ?? '')->not->toContain('bg-card');
});
