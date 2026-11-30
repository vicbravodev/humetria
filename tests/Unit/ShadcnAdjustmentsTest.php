<?php

declare(strict_types=1);

function uiComponent(string $name): string
{
    return (string) file_get_contents(__DIR__."/../../resources/js/components/ui/{$name}.tsx");
}

it('leaves no shadcn default that breaks the design system', function (string $forbidden): void {
    $offenders = [];

    foreach ((array) glob(__DIR__.'/../../resources/js/components/ui/*.tsx') as $file) {
        if (str_contains((string) file_get_contents($file), $forbidden)) {
            $offenders[] = basename($file);
        }
    }

    expect($offenders)->toBe([]);
})->with([
    'ring-[3px]', 'ring-ring/50', 'shadow-xs', 'md:text-sm', 'dark:bg-input/30',
    'destructive-foreground', 'dark:bg-destructive/60', 'ring-ring/', 'outline-ring/',
    // A lighter tint drops white text under 4.5:1; hover brightens the solid fill instead (pantallas: .btn-p:hover).
    'hover:bg-primary/90', 'hover:bg-destructive/90',
    // 12 px is below caption, the minimum of the system (tokens.json): a badge, a group label or a shortcut goes in text-caption.
    'text-xs',
]);

it('keeps shadows only on floating surfaces', function (string $component): void {
    expect(uiComponent($component))->not->toContain('shadow-sm');
})->with(['button', 'input', 'card', 'select', 'checkbox', 'badge', 'toggle', 'sidebar']);

it('sizes controls to 44 px and focuses with a solid outline', function (string $component): void {
    expect(uiComponent($component))
        ->toContain('h-11')
        ->toContain('focus-visible:outline-ring');
})->with(['button', 'input', 'select']);

it('never lets outline-none cancel the focus-visible outline', function (): void {
    $offenders = [];

    foreach ((array) glob(__DIR__.'/../../resources/js/components/ui/*.tsx') as $file) {
        $source = (string) file_get_contents($file);

        if (str_contains($source, 'outline-none')
            && str_contains($source, 'focus-visible:outline-2')
            && ! str_contains($source, 'focus-visible:outline-solid')) {
            $offenders[] = basename($file);
        }
    }

    expect($offenders)->toBe([]);
});

it('sizes buttons as Button.md requires', function (string $size, string $classes): void {
    $sizes = explode('size: {', uiComponent('button'), 2)[1] ?? '';
    preg_match('/\b'.$size.':\s*"([^"]*)"/', $sizes, $match);

    expect(explode(' ', $match[1] ?? ''))->toContain(...explode(' ', $classes));
})->with([
    'default 44 px' => ['default', 'h-11'],
    'sm 36 px visible with a 44 px touch area' => ['sm', "h-9 relative before:absolute before:inset-x-0 before:-inset-y-1 before:content-['']"],
    'lg 52 px' => ['lg', 'h-13'],
    'icon 44x44' => ['icon', 'size-11'],
]);

// The icon of a button is 16 px in default and sm and 20 px in lg (decisiones.md, «Acabado fino y movimiento»): the base
// sets 16 px on any icon without a size of its own, and lg raises it; cn keeps the later one.
it('sizes the icon of a button to 16 px and to 20 px in lg', function (): void {
    $button = uiComponent('button');
    $sizes = explode('size: {', $button, 2)[1] ?? '';
    preg_match('/\blg:\s*"([^"]*)"/', $sizes, $lg);

    expect(explode('size: {', $button, 2)[0])->toContain("[&_svg:not([class*='size-'])]:size-4")
        ->and(explode(' ', $lg[1] ?? ''))->toContain("[&_svg:not([class*='size-'])]:size-5");
});

// A 20 px count (tabs, sidebar) takes its shape from countPill (tests/js/lib/count-pill.test.ts): a circle with one digit,
// a pill with the strip of its curve with two or more. SidebarMenuBadge is the one counter of lib/counter, placed at the
// end of its row, and its caller passes the shape, which replaces the counter's own round box through cn.
it('leaves the shape of a sidebar count to countPill', function (): void {
    expect(uiComponent('sidebar'))->toContain('counterClass("accent", "pointer-events-none absolute right-2.5 select-none")')
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/lib/counter.ts'))->toContain("'inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5")
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/components/nav-main.tsx'))->toContain('<SidebarMenuBadge className={countPill(item.badge)}>')
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/lib/count-pill.ts'))->toContain("'pill-5 shrink-0 pill-pad-1.75'");
});

it('trims only the side of a button that holds its icon, at either end', function (string $size, string $classes): void {
    $sizes = explode('size: {', uiComponent('button'), 2)[1] ?? '';
    preg_match('/\b'.$size.':\s*"([^"]*)"/', $sizes, $match);

    expect(explode(' ', $match[1] ?? ''))
        ->toContain(...explode(' ', $classes))
        ->not->toContain('has-[>svg]:px-3', 'has-[>svg]:px-2.5', 'has-[>svg]:px-4');
})->with([
    'default' => ['default', 'px-4 has-[>svg:first-child]:ps-3 has-[>svg:last-child]:pe-3'],
    'sm' => ['sm', 'px-3 has-[>svg:first-child]:ps-2.5 has-[>svg:last-child]:pe-2.5'],
    'lg' => ['lg', 'px-6 has-[>svg:first-child]:ps-4 has-[>svg:last-child]:pe-4'],
]);

// Loading keeps the button exactly as wide (auditoria-ui-ux.md, §5): its content stays in the flow with its text
// transparent (still the button's name for a screen reader) and its icons hidden, the spinner turns on top of it, and the
// spinner goes last so a leading icon is still the first child; a trailing icon is then the one before the spinner.
// It is never `disabled` while loading: a disabled button drops the focus to the body when it was pressed from the keyboard,
// and fades to 50 % with its spinner. It says so with `aria-disabled` and a click (or Enter in a field) sends nothing.
it('keeps a loading button as wide as it was, busy, with its focus and its spinner in full', function (): void {
    expect(uiComponent('button'))
        ->toContain('loading?: boolean')
        ->not->toContain('disabled={props.disabled === true || loading}')
        ->toContain('aria-disabled={loading || props["aria-disabled"]}')
        ->toMatch('/onClick=\{\(event\) => \{\s*if \(loading\) \{\s*event\.preventDefault\(\)\s*return\s*\}\s*props\.onClick\?\.\(event\)/')
        ->toContain('aria-busy={loading || undefined}')
        ->toContain('relative [-webkit-text-fill-color:transparent] [&>svg]:invisible')
        ->toContain('data-slot="button-spinner" className="absolute inset-0 grid place-items-center"')
        ->toContain('has-[>svg+[data-slot=button-spinner]]:pe-3')
        ->toContain('has-[>svg+[data-slot=button-spinner]]:pe-2.5')
        ->toContain('has-[>svg+[data-slot=button-spinner]]:pe-4');
});

// Saved in place (design-system.md, «Movimiento», acuse): the spinner gives way to a check for a moment, as wide as at rest.
// It is drawn only: the toast the server sends says what was saved, and is the one a screen reader hears.
it('turns a button into a brief check once its form is saved, as wide as it was', function (): void {
    expect(uiComponent('button'))
        ->toContain('done?: boolean')
        ->toContain('(loading || done) && loadingClasses')
        ->toContain('data-slot="button-done" aria-hidden="true"')
        ->toContain('motion-safe:animate-in motion-safe:zoom-in-75 motion-safe:fade-in-0 duration-fast ease-out')
        // As big as the button's icons: 16 px in default and sm, 20 in lg (its size comes from the button, not its own).
        ->toContain('<Check className="motion-safe:animate-in')
        ->not->toContain('<Check className="size-');
});

// A Slot renders one child, so it has nowhere to put the spinner: with asChild the prop does not apply (Button.md).
it('leaves loading out of a button rendered asChild', function (): void {
    expect(uiComponent('button'))->toContain('if (asChild) {')
        ->and((string) file_get_contents(__DIR__.'/../../docs/design-system/componentes/Button.md'))
        ->toContain('`loading`')
        ->toContain('Con `asChild` `loading` no aplica');
});

// A spinner written by hand inside a button widens it by its 16 px plus the gap: the button carries it with `loading`.
it('never puts a hand-made loading spinner inside a Button', function (): void {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/js'));

    foreach ($files as $file) {
        if (! str_ends_with((string) $file, '.tsx')) {
            continue;
        }

        preg_match_all('/<Button\b.*?<\/Button>/s', (string) file_get_contents((string) $file), $buttons);

        foreach ($buttons[0] as $button) {
            if (preg_match('/&&\s*\(?\s*<Spinner\b/', $button) === 1) {
                $offenders[] = basename((string) $file);
            }
        }
    }

    expect(array_values(array_unique($offenders)))->toBe([]);
});

// The pill (DESIGN.md, «Badges»; auditoria-ui-ux.md, §2.1): one utility in app.css holds the formula. pill-{h} fixes the
// height and the round ends and adds to the text's padding the strip the curve hides, (1 − π/4)·r; pill-pad-{n} sets that
// base padding; pill-lead-{size} puts a dot or icon at the start concentric with the curve, its center r from the edge,
// and pill-trail-{size} does the same at the end.
it('keeps the formula of the pill in one utility of app.css', function (): void {
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    expect($css)
        ->toContain('@utility pill-* {')
        ->toContain('--pill-h: --value([length]);')
        ->toContain('--pill-h: calc(var(--spacing) * --value(number));')
        ->toContain('border-radius: calc(var(--pill-h) / 2);')
        ->toMatch('/padding-inline: calc\(\s*var\(--pill-pad, 0\.625rem\) \+ \(1 - pi \/ 4\) \* var\(--pill-h\) \/ 2\s*\);/')
        ->toContain('@utility pill-pad-* {')
        ->toContain('@utility pill-lead-* {')
        ->toMatch('/padding-inline-start: calc\(\s*\(var\(--pill-h\) - var\(--spacing\) \* --value\(number\)\) \/ 2\s*\);/')
        ->toContain('@utility pill-trail-* {')
        ->toMatch('/padding-inline-end: calc\(\s*\(var\(--pill-h\) - var\(--spacing\) \* --value\(number\)\) \/ 2\s*\);/');
});

it('gives the text of a pill back the strip its round end hides: (1 − π/4) of the radius', function (): void {
    // The dot sits concentric in the start's curve ((26 − 6) / 2 = 10 px); the text side adds the strip.
    expect(uiComponent('badge'))
        ->toContain('pill-[26px] pill-lead-1.5')
        ->toContain('before:size-1.5')
        ->not->toContain('rounded-full border px-')
        ->not->toContain('pe-[calc(');

    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/topic-chips.tsx'))
        ->toContain('pill-[30px]')
        ->not->toContain('px-[calc(');
});

// Hand-made pills with text, by height (auditoria-ui-ux.md, §2.1): each takes the utility instead of rounded-full + px-*.
it('draws the hand-made pills with text with the pill utility', function (string $file, string $classes, string $before): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$file))
        ->toContain(...explode(' ', $classes))
        ->not->toContain($before);
})->with([
    // A state, a count or a chosen thing is a Badge (26 px) or a ChosenChip (32 px), which draw the pill themselves.
    'chosen chip, 32 px with what goes before and its button' => ['components/humetria/chosen-chip.tsx', 'pill-8 pill-lead-6 pill-trail-6', 'h-8 max-w-full items-center gap-1.5 rounded-full'],
    'more people, 32 px' => ['components/campaigns/chosen-people-field.tsx', '<ChosenChip', 'h-8 items-center rounded-full bg-accent px-2.5'],
    'Humi suggestions, 44 px and 36 px from xl' => ['components/assistant/humi-suggestions.tsx', 'pill-11 xl:pill-9 pill-pad-3', 'rounded-full border border-input bg-card px-3'],
    'risk label, 36 px' => ['components/humetria/risk-level.tsx', 'pill-9 pill-pad-3.5', 'min-h-9 items-center rounded-full px-3.5'],
    'kiosk offline, 26 px with its dot' => ['components/attendance/kiosk-status.tsx', '<Badge', 'rounded-full bg-risk-alto-bg px-3'],
    'survey intro, 36 px with its icon' => ['components/campaigns/survey/intro-chip.tsx', 'pill-9 pill-pad-3 pill-lead-4', 'rounded-full bg-muted px-3'],
    'engagement intro, 36 px with its icon' => ['components/engagement/survey/intro-chip.tsx', 'pill-9 pill-pad-3 pill-lead-4', 'rounded-full bg-muted px-3'],
    'centers of a guide, 26 px with its icon' => ['components/campaigns/guide-sizes.tsx', '<ChosenChip', 'rounded-full bg-accent px-2.5'],
    'areas, 26 px' => ['components/tenancy/work-center-areas.tsx', '<ChosenChip', 'rounded-full bg-secondary px-2.5'],
    'sidebar warning, 26 px' => ['components/app-sidebar.tsx', '<Badge', 'rounded-full bg-warning px-2.5'],
    'week status, 32 px' => ['components/attendance/week-heading.tsx', '<Badge', 'rounded-full px-3'],
    'org chart filter, 24 px with its dot' => ['components/organization/org-chart-header.tsx', '<Badge', 'rounded-full bg-accent px-2.5'],
    'seating task, 24 px' => ['components/seating/portal-task-card.tsx', '<Badge', 'rounded-full bg-primary px-2.5'],
    'worker home, 24 px' => ['components/worker-access/home-sections.tsx', '<Badge', 'rounded-full bg-primary px-2.5'],
    'onboarding tag, 24 px' => ['components/tenancy/onboarding-tag.tsx', '<Badge', 'rounded-full px-2.5'],
    'telework settings, 22 px' => ['components/telework/settings-form.tsx', '<Badge', 'rounded-full bg-muted px-2.5'],
    'committee, 22 px' => ['components/telework/register-committee-form.tsx', '<Badge', 'rounded-full bg-muted px-2.5'],
    'privacy, 22 px' => ['pages/tenancy/privacy.tsx', '<Badge', 'rounded-full bg-muted px-2.5'],
    'screened row, 22 px' => ['components/results/screened-row.tsx', '<Badge', 'rounded-full px-2.5'],
    // The hint of a report part is a line of caption with its icon, no longer a pill.
    'report hint, a caption with its icon' => ['components/compensation/report-part.tsx', 'text-caption text-muted-foreground print:hidden', 'rounded-full border bg-muted px-2.5'],
    'team of a person, 24 px with its chevron' => ['components/organization/org-person-node.tsx', 'pill-6 pill-trail-3', 'h-6 -translate-x-1/2 items-center gap-1 rounded-full border bg-card px-2.5'],
    'chosen person, 32 px with initials and its button' => ['components/campaigns/chosen-person-chip.tsx', '<ChosenChip', 'pr-1.5 pl-1'],
    'landing nav, 36 px' => ['components/landing/header-nav.tsx', 'pill-9 pill-pad-4', 'h-9 items-center rounded-full px-4'],
    'landing resources, its chevron at the end' => ['components/landing/resources-menu.tsx', 'pill-trail-3.5', "cn('gap-1.5', triggerClassName)}"],
    'landing tools, its chevron at the end' => ['components/landing/tools-menu.tsx', 'pill-trail-3.5', "cn('gap-1.5', triggerClassName)}"],
    'landing demo, 36 px and 44 px on a phone' => ['components/landing/landing-header.tsx', 'pill-9 pill-pad-4 max-sm:pill-11', 'rounded-full px-4 max-sm:h-11'],
    'privacy notice home, 36 px' => ['components/landing/privacy-notice-header.tsx', 'pill-9 pill-pad-4', 'ml-1 rounded-full px-4'],
    'tool page pick, 44 px' => ['components/landing/tool-page-pick.tsx', 'pill-11 pill-pad-4 whitespace-nowrap', 'min-h-11 rounded-full border px-4'],
    'roadmap filters, 44 px' => ['components/landing/roadmap-filters.tsx', 'pill-11 pill-pad-4', 'min-h-11 shrink-0 items-center gap-2 rounded-full border px-4'],
    'article tool, 44 px' => ['components/blog/article-header.tsx', 'pill-11 pill-pad-3.5 whitespace-nowrap', 'min-h-11 items-center rounded-full bg-family-soft px-3.5'],
    'blog pages, 44 px' => ['components/blog/blog-pagination.tsx', 'pill-11 pill-pad-5', 'min-h-11 items-center rounded-full border px-5'],
    'count of a tab, 20 px' => ['components/humetria/count-tabs.tsx', 'countPill(', 'rounded-full px-[7px]'],
    'count of a sidebar item, 20 px' => ['components/nav-main.tsx', 'countPill(', 'rounded-full px-[7px]'],
    'count of a sidebar subitem, 20 px' => ['components/nav-submenu.tsx', 'countPill(', 'rounded-full bg-sidebar-accent px-[7px]'],
    'count of a sidebar family, 20 px' => ['components/nav-group.tsx', 'countPill(', 'rounded-full bg-sidebar-accent px-[7px]'],
    'count of a company tab, 20 px' => ['components/tenancy/company-tabs.tsx', 'countPill(', 'rounded-full px-[7px]'],
    // The record of a person's leave switches its parts with CountTabs, whose count is countPill's (row above).
    'count of a leave tab, 20 px' => ['components/leave/record-body.tsx', '<CountTabs', 'rounded-full px-[7px]'],
    'inspection line, 20 px' => ['components/landing/inspection-line.tsx', 'pill-5 pill-pad-2 leading-5', 'rounded-full px-2 py-1'],
    'file ready, 38 px with its icon' => ['components/landing/results-visual.tsx', 'pill-[38px] pill-pad-3.5 pill-lead-4', 'rounded-full bg-risk-bajo-bg px-3.5 py-2'],
    'next milestone, 22 px' => ['components/landing/legal-calendar.tsx', 'pill-[22px] pill-pad-2', 'rounded-full bg-family px-2 py-0.5'],
    'roadmap area, 28 px' => ['components/landing/roadmap-card.tsx', 'pill-7', 'rounded-full border px-2.5 py-0.5'],
    'tool page step, 26 px' => ['components/landing/tool-page-step-stage.tsx', 'pill-[26px]', 'rounded-full bg-family px-2.5 py-1'],
    'guides by center, 26 px' => ['components/blog/diagrams/nom035-guias-por-centro.tsx', 'pill-[26px] pill-pad-3', 'rounded-full bg-family px-3 py-1'],
    'blog card tool, 22 px' => ['components/blog/blog-card.tsx', 'pill-[22px]', 'rounded-full bg-family-soft px-2.5 py-0.5'],
    'measures of a column, 20 px' => ['components/seating/measure-column.tsx', '<Badge', 'rounded-full bg-card px-2'],
    // Who sees a Ley Silla screen is said by WorkerFrame's `privacy`, a line in primary, no longer a pill of its own.
    'seating portal privacy, a line of WorkerFrame' => ['components/worker-frame.tsx', 'data-test="portal-privacy"', 'rounded-full bg-accent px-3 py-1'],
    'direct reports, 16 px' => ['components/organization/org-person-lines.tsx', '<Badge', 'rounded-full bg-secondary px-1.5'],
    'Humi to the end, 34 px with its icon' => ['components/assistant/humi-thread.tsx', 'pill-[34px] pill-pad-3 pill-lead-4', 'rounded-full border bg-card px-3 py-1.5'],
    'portal tab count, 20 px' => ['components/worker-access/portal-tab-content.tsx', 'pill-5 pill-pad-1.5', 'rounded-full px-1.5'],
    'leave statements count, 24 px' => ['components/leave/portal-statements.tsx', '<Badge', 'rounded-full bg-primary px-2'],
]);

it('styles the dialog as Dialog.md requires', function (): void {
    expect(uiComponent('dialog'))
        ->toContain('bg-black/48')
        ->toContain('bg-popover')
        ->toContain('rounded-xl')
        ->not->toContain('bg-black/80')
        ->not->toContain('focus:ring-2');
});

it('slides a sheet in within 300 ms on the drawer curve, floating, with the system focus on its close button', function (): void {
    expect(uiComponent('sheet'))
        ->toContain('shadow-float')
        ->toContain('ease-drawer')
        ->toContain('data-[state=open]:duration-slow')
        ->toContain('data-[state=closed]:duration-base')
        ->toContain('focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring')
        ->not->toContain('shadow-lg')
        ->not->toContain('ease-in-out')
        ->not->toContain('duration-500')
        ->not->toContain('focus:ring')
        ->not->toContain('focus:outline-hidden');
});

// Nested radii: the inner one is the outer one less the border and the padding (10 − 1 − 4 = 5 → rounded-sm, 6 px).
it('rounds what sits inside a padded surface with the outer radius less its border and padding', function (): void {
    expect(uiComponent('select'))
        ->toContain('rounded-lg border shadow-float')
        ->toContain('cursor-default items-center gap-2 rounded-sm py-2')
        ->not->toContain('cursor-default items-center gap-2 rounded-md py-2');

    // The submenu is a menu like the main one: the same 10 px around options of 6.
    expect(uiComponent('dropdown-menu'))
        ->toContain('overflow-hidden rounded-lg border p-1 shadow-float')
        ->not->toContain('overflow-hidden rounded-md border p-1 shadow-float');

    // The close button sits 8 px inside a 14 px dialog with a 1 px border: 14 − 1 − 8 = 5 → 6 px.
    expect(uiComponent('dialog'))->toContain('absolute top-2 right-2 inline-flex size-11 items-center justify-center rounded-sm');
    // A sheet's close button sits 4 px inside it. FormSheet floats with a 14 px radius from the tablet up: 14 − 4 = 10 →
    // rounded-lg there. The portal's sheet rounds its top with radius-xl too: 14 − 4 = 10, rounded-lg.
    expect(uiComponent('sheet'))->toContain('data-sheet-close=""');
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/form-sheet.tsx'))
        ->toContain('sm:rounded-xl')
        ->toContain('sm:[&>[data-sheet-close]]:rounded-lg');
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/phone-sheet.tsx'))
        ->toContain('rounded-t-xl')
        ->toContain('absolute top-1 right-1 inline-flex size-11 items-center justify-center rounded-lg');
});

it('blurs the page lightly behind every modal, on top of the dark veil', function (string $component, string $veil): void {
    expect(uiComponent($component))->toContain("{$veil} backdrop-blur-[4px]");
})->with([
    'dialog' => ['dialog', 'bg-black/48'],
    'sheet' => ['sheet', 'dark:bg-black/55'],
]);

it('puts the safe action of a confirmation dialog in an outline button', function (string $component): void {
    $source = (string) file_get_contents(__DIR__."/../../resources/js/components/{$component}.tsx");

    expect($source)->toMatch('/<DialogClose asChild>\s*<Button\s+variant="outline"/');
})->with(['humetria/form-dialog', 'humetria/confirm-dialog']);

it('sizes the checkbox box at 20 px', function (): void {
    expect(uiComponent('checkbox'))->toContain('size-5')->not->toContain('size-4 shrink-0');
});

it('lists select options in body text with a 40 px row', function (): void {
    expect(uiComponent('select'))->toContain('min-h-10')->toContain('text-base')->not->toContain('py-1.5 pr-8 pl-2 text-sm');
});

it('animates what opens and closes with the strong ease-out, from its trigger', function (string $component, string $origin): void {
    expect(uiComponent($component))
        ->toContain('ease-out')
        ->toContain("origin-(--radix-{$origin}-content-transform-origin)");
})->with([
    ['select', 'select'],
    ['popover', 'popover'],
    ['dropdown-menu', 'dropdown-menu'],
]);

it('marks a badge with a dot on a soft fill, never a solid block of color', function (): void {
    expect(uiComponent('badge'))
        ->toContain('before:rounded-full')
        ->toContain('text-caption')
        ->not->toContain('bg-primary text-primary-foreground')
        ->not->toContain('bg-destructive text-on-destructive');
});

it('opens a dialog with a short scale-in and closes it faster', function (): void {
    expect(uiComponent('dialog'))
        // It comes from its button: a few pixels from the side of what opened it (lib/dialog-origin.ts), and leaves back there.
        ->toContain('ref={startFromOpener}')
        ->toContain('data-[state=open]:zoom-in-96')
        ->toContain('data-[state=open]:duration-base')
        ->toContain('data-[state=closed]:duration-fast')
        ->toContain('ease-out');
});

it('folds the sidebar with its own icons, not the starter kit panel icon', function (): void {
    $offenders = [];
    $files = frontendSourceFiles();

    foreach ($files as $file) {
        if (str_contains((string) file_get_contents((string) $file), 'PanelLeft')) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

it('writes every multi-line field with the Textarea primitive, styled as Input', function (): void {
    $offenders = [];
    $files = frontendSourceFiles();

    foreach ($files as $file) {
        if (! str_contains($file->getPathname(), '/components/ui/') && str_contains((string) file_get_contents((string) $file), '<textarea')) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([])
        ->and(uiComponent('textarea'))
        ->toContain('min-h-24')
        ->toContain('hover:border-muted-foreground')
        ->toContain('focus-visible:outline-ring')
        ->toContain('aria-invalid:shadow-[inset_0_0_0_1px_var(--destructive)]');
});

// A tooltip waits 300 ms before the first one shows, so passing the cursor over the page does not flash them; once one
// is open, the next ones show at once while the cursor moves between them (decisiones.md, «Acabado fino y movimiento»).
it('waits 300 ms before the first tooltip and none for the next ones', function (): void {
    expect(uiComponent('tooltip'))
        ->toContain('delayDuration = 300')
        ->toContain('skipDelayDuration = 300')
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/app.tsx'))
        ->toContain('<TooltipProvider>')
        ->not->toContain('delayDuration');
});

// A loading placeholder is the muted surface of the design system, without opacity on a token (design-system.md, «Color»).
it('draws the loading skeleton in muted', function (): void {
    expect(uiComponent('skeleton'))->toContain('bg-muted animate-pulse rounded-md')->not->toContain('bg-primary/10');
});

// A sheet floats (shadow-float, the second of the two levels), slides in under 300 ms with the drawer ease, and closes with
// the same button as Dialog: a solid muted icon and the focus outline of the design system.
it('styles the sheet as a floating surface that opens fast and closes like a dialog', function (): void {
    expect(uiComponent('sheet'))
        ->toContain('shadow-float')
        ->toContain('ease-drawer')
        ->toContain('data-[state=open]:duration-slow')
        ->toContain('text-muted-foreground hover:bg-accent hover:text-foreground')
        ->toContain('focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring')
        ->not->toContain('shadow-lg')
        ->not->toContain('duration-500')
        ->not->toContain('ease-in-out')
        ->not->toContain('opacity-70')
        ->not->toContain('focus:ring-2');
});

// Caption is one step (13/18, 500, 0.02em: tokens.json), so a primitive writes text-caption and nothing else next to it; a
// title of an alert keeps the tracking of its text; an item of a menu takes the radius of a control (radius-md) and the
// arrow of a tooltip the radius of a mark, not the 6 px of the focus of an inline link.
it('writes the shadcn primitives with the steps and radii of the design system', function (string $component, string $byHand): void {
    expect(uiComponent($component))->not->toContain($byHand);
})->with([
    'alert title tracked tight' => ['alert', 'tracking-tight'],
    'table head caption by hand' => ['table', 'text-[13px]'],
    'badge caption by hand' => ['badge', 'text-[13px]'],
    'tooltip caption by hand' => ['tooltip', 'text-[13px]'],
    'calendar weekday caption by hand' => ['calendar', 'text-[13px]'],
    'sidebar group label weight next to caption' => ['sidebar', 'text-caption font-medium'],
    'sidebar group label tracking next to caption' => ['sidebar', 'tracking-[0.02em]'],
    'menu items in the radius of an inline focus' => ['dropdown-menu', 'rounded-sm'],
    'tooltip arrow with a radius of its own' => ['tooltip', 'rounded-[2px]'],
]);

it('writes caption in the primitives that label something small', function (string $component): void {
    expect(uiComponent($component))->toContain('text-caption');
})->with(['table', 'badge', 'tooltip', 'calendar', 'sidebar']);

it('rounds the arrow of a tooltip as a mark', function (): void {
    expect(uiComponent('tooltip'))->toContain('rounded-mark');
});

// Iconografía (design-system.md, componentes/Icon.md): an icon inside a button or an item of a menu draws at 16 px, unless
// it sets its own size; 20 px is the navigation, 24 px an icon on its own.
it('draws the icon of a button and of a menu item at 16 px', function (string $component): void {
    expect(uiComponent($component))->toContain("[&_svg:not([class*='size-'])]:size-4");
})->with(['button', 'dropdown-menu']);

it('documents the icon of a button at 16 px', function (string $doc): void {
    expect((string) file_get_contents(__DIR__."/../../{$doc}"))
        ->toContain('16 px dentro de un botón o de un elemento de menú')
        ->not->toContain('20 px en botones');
})->with(['docs/design-system/design-system.md', 'docs/design-system/componentes/Icon.md']);
