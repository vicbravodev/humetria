<?php

declare(strict_types=1);

/*
 * The app frame outside the sidebar (settings, security, sign-in, the error page) speaks the scale of the design system
 * (docs/design-system/design-system.md): h3 in 20/28, steps of 4 px, Figtree up to 600, the radius and tile tokens and the
 * ellipsis «…». Each case names the file and what it wrote by hand.
 */

function frameSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/'.$path);
}

it('writes the frame with the scale of the design system', function (string $path, string $byHand): void {
    expect(frameSource($path))->not->toContain($byHand);
})->with([
    'theme section title in 18/26' => ['components/settings/theme-choice.tsx', 'text-lg leading-[26px]'],
    'theme section gap of 18' => ['components/settings/theme-choice.tsx', 'gap-[18px]'],
    // A theme is an option of the design system (OptionCard): its border, its accent and its 500, not a card and a radio of its own.
    'theme cards as buttons drawn by hand' => ['components/settings/theme-choice.tsx', 'aria-pressed'],
    'theme radio of 1.5 px' => ['components/settings/theme-choice.tsx', 'border-[1.5px]'],
    'password section title in 18/26' => ['components/settings/update-password-form.tsx', 'text-lg leading-[26px]'],
    'profile gap of 22' => ['components/settings/profile-form.tsx', 'gap-[22px]'],
    'profile footer of 18' => ['components/settings/profile-form.tsx', 'pt-[18px]'],
    'settings card of 20 and 28' => ['layouts/settings/layout.tsx', 'p-5 md:p-7'],
    'danger zone of 18' => ['components/delete-user.tsx', 'py-[18px]'],
    // A card in p-6; the dialog is FormDialog, with its field named out loud (design-system.md, «Formularios»).
    'danger zone padding of 20' => ['components/delete-user.tsx', 'p-5'],
    'delete account dialog drawn by hand' => ['components/delete-user.tsx', '<DialogFooter'],
    'delete account password named only to a screen reader' => ['components/delete-user.tsx', 'sr-only'],
    'delete account password named by its placeholder' => ['components/delete-user.tsx', 'placeholder='],
    'recovery codes in 700' => ['components/two-factor/recovery-codes-list.tsx', 'font-bold'],
    'three dots while registering a key' => ['components/passkeys/passkey-register.tsx', "'Registrando...'"],
    'access title in 28 px' => ['components/auth-heading.tsx', 'text-[28px]'],
    'access tile of its own' => ['components/auth-heading.tsx', 'size-[52px]'],
    'access promise in 32 px' => ['layouts/auth/auth-promises.tsx', 'text-[32px]'],
    'access panel radius of 18' => ['layouts/auth/auth-promises.tsx', 'rounded-[18px]'],
    'access promises gap of 18' => ['layouts/auth/auth-promises.tsx', 'gap-[18px]'],
    // What is promised is done: CircleCheck in primary, never a circle drawn by hand around a check.
    'access promise check in a circle by hand' => ['layouts/auth/auth-promises.tsx', 'rounded-full bg-card'],
    'access promise gap of 14' => ['layouts/auth/auth-promises.tsx', 'gap-3.5'],
    // The manual key of 2FA is a field with its button inside the box (Input.md): InputGroup, not a box of its own.
    'manual 2FA key box by hand' => ['components/two-factor/two-factor-setup-step.tsx', 'rounded-xl border border-border'],
    'manual 2FA key with no focus' => ['components/two-factor/two-factor-setup-step.tsx', 'outline-none'],
    'panel blocks 36 px apart' => ['pages/dashboard.tsx', 'gap-9'],
    // The actions stuck to the foot of the portal, on the 4 px scale: 10 px pushed the bar of Marcar past its 200 px.
    'portal actions 10 px apart' => ['components/person-frame.tsx', 'flex-col gap-2.5'],
    'portal actions with no network 10 px apart' => ['components/attendance/offline-frame.tsx', 'flex-col gap-2.5'],
]);

it('draws the promises of the access with CircleCheck and the manual 2FA key with InputGroup', function (): void {
    expect(frameSource('layouts/auth/auth-promises.tsx'))->toContain('<CircleCheck')
        ->and(frameSource('components/two-factor/two-factor-setup-step.tsx'))->toContain('<InputGroup')->toContain('size-11');
});

it('titles an access screen in h1 with its icon in IconTile', function (): void {
    expect(frameSource('components/auth-heading.tsx'))
        ->toContain('text-h1')
        ->toContain('<IconTile');
});

// What the sign-in screens confirm (a link sent, a password reset) is a message to read in line: Alert.md.
it('confirms what happened on an access screen with Alert, not a status line of its own', function (string $path): void {
    expect(frameSource($path))
        ->toContain('<AuthStatus')
        ->not->toMatch('/<p\s+role="status"/');
})->with(['pages/auth/login.tsx', 'pages/auth/verify-email.tsx']);

it('draws the confirmation of an access screen with Alert', function (): void {
    expect(frameSource('components/auth-status.tsx'))->toContain('<Alert>');
});

it('draws the icon of the two-factor dialog with IconTile, not the starter kit grid with its shadow', function (): void {
    expect(frameSource('components/two-factor/two-factor-setup-modal.tsx'))
        ->toContain('<IconTile')
        ->not->toContain('GridScanIcon');
});

// Quién firma la página (design-system.md, «Logo y white label»): CompanyMark, never Logo directly. AppErrorFallback keeps
// Logo: it wraps the Inertia app from outside, with no props and no company to sign with.
it('signs the error page with CompanyMark, the company when there is one', function (): void {
    expect(frameSource('pages/error.tsx'))
        ->toContain('<CompanyMark')
        ->not->toContain("from '@/components/humetria/logo'");
});

it('speaks to the person in the panel as tú when the company is paused', function (): void {
    expect(frameSource('components/tenant-blocked-dialog.tsx'))
        ->not->toContain('Su acceso')
        ->toContain('Tu acceso se pausó.');
});

// The access screens (docs/design-system/design-system.md): blocks 32 px apart, the skeleton of the design system, the
// border of a control in `input`, and the focus outline of the design system on the link that switches the 2FA mode.
it('builds the access screens with the steps, the skeleton, the borders and the focus of the design system', function (): void {
    expect(frameSource('layouts/auth/auth-split-layout.tsx'))->not->toContain('gap-7')->toContain('gap-8')
        ->and(frameSource('components/two-factor/recovery-codes-list.tsx'))->toContain('<Skeleton')->not->toContain('bg-muted-foreground/20')
        ->and(frameSource('components/passkeys/passkey-register.tsx'))->not->toContain('border-foreground/20')
        ->and(frameSource('pages/auth/two-factor-challenge.tsx'))->toContain('focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring');
});

// Focus (design-system.md, «Foco»): 2 px in ring with 2 px apart, except inside a box that clips what grows outside it,
// where the outline goes inward. These are the only ones that draw it inward, each inside a box that clips.
const INWARD_FOCUS = [
    'components/attendance/correction-list-item.tsx' => 'A row that fills the card of the list of corrections.',
    'components/attendance/offline-mark-list-item.tsx' => 'A row that fills the card of the marks taken with no network.',
    'components/assistant/humi-history-list.tsx' => 'A conversation of Humi\'s history and its «Borrar», which fill their row inside the scrolling history.',
    'components/attendance/zone-place-search.tsx' => 'A result of the search of places, inside its scrolling list.',
    'components/compensation/scenario-start-row.tsx' => 'A row that fills the card of the ways to start a scenario.',
    'components/conversations/message-list.tsx' => 'The messages of a conversation, a region that scrolls and fills its card edge to edge, which clips its corners.',
    'components/demos/demo-request-item.tsx' => 'A row that fills the card of the demo requests.',
    'components/expenses/portal-lines-field.tsx' => '«Agregar concepto», a row that fills the card of the lines of a request, which clips its corners.',
    'components/expenses/team-request-card.tsx' => 'A request of the team, a button that fills its card, which clips its corners.',
    'components/humetria/section-tabs.tsx' => 'A tab of the parts of a long report, inside the bar that scrolls sideways.',
    'components/humetria/page-tabs.tsx' => 'A tab of the pages of a menu entry, inside the row that scrolls sideways on a phone.',
    'components/humetria/list-row.tsx' => 'A row of a GroupedList, which fills its card and clips its corners.',
    'components/mobile-tab-control.tsx' => 'A tab of the floating bar of the phone, which clips its pills.',
    'components/onboarding/document-viewer-photo.tsx' => 'The photo of a document, a button that fills the box where it scrolls once enlarged.',
    'components/recruitment/vacancy-stage-strip.tsx' => 'A stage of a vacancy\'s pipeline that fills its cell in the strip, which clips its corners.',
    'components/results/screened-row.tsx' => 'A row that fills the card of the people of Guía I.',
    'components/telework/question-group.tsx' => 'A question of the checklist that fills its group, which clips its corners.',
    'components/tenancy/company-module-switch.tsx' => 'A module of a company, a switch that fills its row in the card of the modules.',
    'components/tenancy/company-row.tsx' => 'A row that fills the card of the companies of the console.',
    'components/ui/picker.tsx' => 'An option of the picker inside its scrolling list.',
    'components/humetria/portal-tab-bar.tsx' => 'A tab of the floating bar of the portal, which clips its pills.',
];

it('draws the focus inward only inside a box that clips', function (): void {
    $found = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (preg_match('/-outline-offset-2|outline-offset-\[-2px\]/', (string) file_get_contents((string) $file)) === 1) {
            $found[] = $path;
        }
    }

    sort($found);
    $listed = array_keys(INWARD_FOCUS);
    sort($listed);

    expect($found)->toBe($listed);
});

// Every focus outline stands 2 px off what it marks (design-system.md, «Espacio, forma y profundidad»), or inward inside a
// box that clips: an outline with no offset sat on the edge of «Atrás» of the portal and of «Ver mi semana». The shadcn
// primitives and the public site keep their own.
it('separates every focus outline from what it marks', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (str_starts_with($path, 'components/ui/') || str_starts_with($path, 'components/landing/') || str_starts_with($path, 'components/blog/')) {
            continue;
        }

        preg_match_all('/["\'`]([^"\'`\n]*focus-visible:outline-2[^"\'`\n]*)["\'`]/', (string) file_get_contents((string) $file), $classes);

        foreach ($classes[1] as $class) {
            if (! str_contains($class, 'outline-offset')) {
                $offenders[] = $path;
            }
        }
    }

    expect($offenders)->toBe([]);
});

// Focus (design-system.md, «Espacio, forma y profundidad»): every link, button, summary and focusable box gets the solid
// 2 px outline in ring with 2 px apart by default, so one with no focus style of its own does not fall back to the
// browser's `auto` ring. `tabindex="-1"` is a target the script moves focus to (a dialog, the main region), not a control.
it('focuses every control with the outline of the design system by default', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))
        ->toMatch('/:where\(a, button, summary, \[tabindex\]:not\(\[tabindex=["\']-1["\']\]\)\):focus-visible \{\s*outline: 2px solid var\(--color-ring\);\s*outline-offset: 2px;\s*\}/');
});
