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
]);

// The code the person types from the message is read and typed digit by digit (design-system.md, «Tipografía»): mono.
it('writes the proof code of the portal in font-mono, which needs no tracking of its own', function (): void {
    expect(adminPortalSource('worker-access/proof-code-form.tsx'))->toContain('font-mono');
});
