<?php

declare(strict_types=1);

/*
 * The screens of the company's administration, the console and the person's portal speak the scale of the design system
 * (docs/design-system/design-system.md, «Tipografía», «Espacio, forma y profundidad» and «Movimiento»): the h1 tracked
 * −0.01em and in its token, radii of 8, 10 and 14 px, cards in p-6 on the 4 px scale, and motion that confirms what was
 * pressed instead of decorating a hover. Each case names the file and what it wrote by hand.
 */

function adminPortalSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

it('writes the administration, console and portal screens with the scale of the design system', function (string $path, string $byHand): void {
    expect(adminPortalSource($path))->not->toContain($byHand);
})->with([
    // A name and an email in the sidebar read in the leading of their step (text-sm 20 px, caption 18 px), not 17.5 px.
    'user info leading tight' => ['user-info.tsx', 'leading-tight'],
    'nav user leading tight' => ['nav-user.tsx', 'leading-tight'],
    'tenant name leading tight' => ['tenant-name.tsx', 'leading-tight'],
    'portal greeting tracked −0.025em' => ['worker-access/home-greeting.tsx', 'tracking-tight'],
    'portal state message tracked −0.025em' => ['worker-access/state-message.tsx', 'tracking-tight'],
    'portal state message radius of 16' => ['worker-access/state-message.tsx', 'rounded-2xl'],
    'portal first use title in 28 px' => ['worker-access/link-first-use.tsx', 'text-[28px]'],
    'portal day card padding of 20' => ['worker-access/home-day-card.tsx', 'card p-5'],
    'applies result radius of 10 by hand' => ['tenancy/applies-result.tsx', 'rounded-[10px]'],
    'work center card padding of 22' => ['tenancy/work-center-card.tsx', 'p-[22px]'],
    'dashboard week padding of 22' => ['tenancy/dashboard-week.tsx', 'p-[22px]'],
    'NOM-035 route notice radius of 16' => ['tenancy/nom035-route-before.tsx', 'rounded-2xl'],
    'NOM-035 route notice padding of 22' => ['tenancy/nom035-route-before.tsx', 'p-[22px]'],
    'demo request detail gap of 22' => ['demos/demo-request-detail.tsx', 'gap-[22px]'],
    'channels gap of 28' => ['tenancy/company-channels-form.tsx', 'gap-7'],
    'channels footer padding of 18' => ['tenancy/company-channels-form.tsx', 'pt-[18px]'],
    'first steps launcher growing on hover' => ['first-steps/first-steps-launcher.tsx', 'hover:scale-105'],
    // A clock, not a KPI, but a figure still: no tracking of its own beyond the −0.01em of its weight.
    'portal day clock tracked −0.025em' => ['worker-access/home-day-card.tsx', 'tracking-tight'],
    'portal proof code spaced 0.3em by hand' => ['worker-access/proof-code-form.tsx', 'tracking-['],
    // The phrase under the title of a screen of the setup is lead (17/24), as under PageHeader.
    'route done phrase in 18/28' => ['tenancy/route-done.tsx', 'text-lg leading-7'],
]);

// A figure «N de M» of the plan and of a company's usage is kpi with tabular figures (design-system.md, «Tipografía»),
// not 24 px by hand.
it('writes the figures of the plan and of a company\'s usage in text-kpi', function (string $path): void {
    expect(adminPortalSource($path))->toContain('text-kpi tabular-nums')->not->toContain('text-2xl font-semibold');
})->with(['tenancy/plan-meter.tsx', 'tenancy/limit-card.tsx', 'tenancy/company-other-usage.tsx', 'tenancy/company-usage.tsx']);

it('writes the phrase under the title of the setup in lead', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/pages/tenancy/onboarding.tsx'))->not->toContain('text-lg leading-7');
});

// The code the person types from the message is read and typed digit by digit (design-system.md, «Tipografía»): mono.
it('writes the proof code of the portal in font-mono, which needs no tracking of its own', function (): void {
    expect(adminPortalSource('worker-access/proof-code-form.tsx'))->toContain('font-mono');
});

/**
 * What the screens of the person's identity render (entering, the key, the link, «No soy yo», the recent proof and the
 * home of the portal): each component of worker-access they import, and what those import in turn.
 *
 * @return list<string>
 */
function workerAccessPortalComponents(): array
{
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $pending = array_map(fn (string $page): string => "pages/worker-access/{$page}.tsx", ['enter', 'home', 'pending', 'account', 'key', 'link', 'not-me', 'proof']);
    $seen = [];

    while ($pending !== []) {
        $path = array_pop($pending);

        if (isset($seen[$path]) || ! is_file($root.'/'.$path)) {
            continue;
        }

        $seen[$path] = true;
        preg_match_all("#from '@/(components/(?:worker-access/[\w/-]+|humetria/portal-[\w-]+))'#", (string) file_get_contents($root.'/'.$path), $imports);

        foreach ($imports[1] as $import) {
            $pending[] = $import.'.tsx';
        }
    }

    $found = array_keys($seen);
    sort($found);

    return $found;
}

// The portal reads at 16 px (design-system.md, «Portal de la persona trabajadora»): nothing of its home or of entering it
// goes in small, meta or caption, nor in capitals. Only the bar at the foot names its tabs under their icons in caption,
// as the tab bar a phone draws, with the count of Pendientes in caption as every counter.
const PORTAL_BAR = ['components/humetria/portal-tab-bar.tsx'];

it('reads the home of the portal and the screens to enter it at 16 px', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (workerAccessPortalComponents() as $path) {
        if (! in_array($path, PORTAL_BAR, true)
            && preg_match('/(?<![\w:-])(?:[a-z]+:)?(?:text-(?:xs|sm|meta|caption)|uppercase)(?![\w-])/', (string) file_get_contents($root.'/'.$path)) === 1) {
            $offenders[] = $path;
        }
    }

    expect(workerAccessPortalComponents())->toContain('components/worker-access/home-account.tsx', 'components/humetria/portal-section-list.tsx', ...PORTAL_BAR)
        ->and($offenders)->toBe([]);
});

it('titles every screen of the portal\'s identity in title-portal, the greeting of its home too', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (workerAccessPortalComponents() as $path) {
        preg_match_all('/<h1\b[^>]*className="([^"]*)"/', (string) file_get_contents($root.'/'.$path), $titles);

        foreach ($titles[1] as $class) {
            if (! str_contains($class, 'text-title-portal') || str_contains($class, 'tracking-')) {
                $offenders[] = $path.': '.$class;
            }
        }
    }

    expect($offenders)->toBe([]);
});

// The text of a large button of the portal (48 to 56 px) is lead, as «Marcar entrada» (design-system.md, «Tipografía»).
it('writes the large buttons of the portal\'s identity in lead', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (workerAccessPortalComponents() as $path) {
        if (str_contains((string) file_get_contents($root.'/'.$path), 'h-14 w-full text-lg')) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

/** @return list<string> the files of the administration, the console, the account and the portal's identity */
function adminPortalFiles(): array
{
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $files = [];

    foreach (['components/tenancy', 'components/demos', 'components/worker-access', 'components/sso', 'components/settings', 'pages/tenancy', 'pages/demos', 'pages/worker-access', 'pages/settings'] as $folder) {
        foreach (frontendSourceFiles($folder) as $file) {
            $files[] = substr((string) $file, strlen($root) + 1);
        }
    }

    sort($files);

    return $files;
}

// A card pads 24 px (design-system.md, «Composición y espacio»: p-6; Card.md: on a phone too) and its blocks sit 24 px
// apart, a page's 32 px: 16, 20 and 28 px are off the steps the rest of the app uses.
it('pads every card of the administration, the console and the portal in p-6, with gaps of 24 or 32 px', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (adminPortalFiles() as $path) {
        if (preg_match('/(?<![\w:-])card\b[^"\'\n]*(?<![\w-])(?:[a-z]+:)?(?:p|px)-(?:4|5|7)(?![\w.-])|(?<![\w-])(?:[a-z]+:)?(?:p|px)-(?:4|5)(?![\w.-])[^"\'`\n]*(?<![\w-])card(?![\w-])|(?<![\w-])(?:[a-z]+:)?(?:gap|px|p)-7(?![\w.-])/', (string) file_get_contents($root.'/'.$path)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

// The detail of a demo request takes the focus when it is opened from the inbox (tabIndex -1), so a reader of the screen
// lands on it; the outline would ring the whole pane on every click, and the keyboard reaches its own controls inside.
it('focuses the detail of a demo request without an outline only because it takes the focus by code', function (): void {
    expect(adminPortalSource('demos/demo-request-detail.tsx'))
        ->toContain('tabIndex={-1}')
        ->not->toContain('focus:outline-none');
});

// A first step already taken is StepNumber `done` (a check in the solid accent), not a circle of its own.
it('marks a first step already taken with StepNumber', function (): void {
    expect(adminPortalSource('first-steps/first-step-item.tsx'))
        ->toContain("step.done ? 'done'")
        ->not->toContain('rounded-full bg-primary');
});

// A level of access chosen is the chosen option of the design system (design-system.md, «Color»: primary marks the chosen
// option): 2 px in primary on accent and in 500, the same for every level, «Sin acceso» too, instead of a solid primary
// fill. The group no longer clips, so its focus stands 2 px outside the level, apart from the 2 px of the chosen one.
it('marks the chosen level of access as the chosen option, with its focus outside', function (): void {
    expect(adminPortalSource('tenancy/level-control.tsx'))
        ->toContain('has-checked:bg-accent')
        ->toContain('has-checked:ring-primary')
        ->toContain('has-checked:font-medium')
        ->not->toContain('has-checked:bg-primary')
        ->not->toContain('has-checked:bg-secondary')
        ->not->toContain('overflow-hidden')
        ->not->toContain('-outline-offset-2');
});

// The columns of the inspection of NOM-035 stand 32 px apart, like its route.
it('spaces the columns of the inspection of NOM-035 32 px apart', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/pages/tenancy/nom035-inspection.tsx'))->not->toContain('gap-6 min-[1240px]');
});
