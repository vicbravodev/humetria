<?php

declare(strict_types=1);

/*
 * The last polish of the design system (docs/design-system/design-system.md, «Espacio, forma y profundidad»,
 * «Movimiento» and «Iconografía»), across every group: radii by their token (8, 10 and 14 px), paddings on the 4 px
 * scale, no shadow on what does not float, the focus outline of the DS and icons at their stroke. Each case names the
 * file and what it wrote by hand.
 */

function polishSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

it('writes every screen with the radii, paddings and depth of the design system', function (string $path, string $byHand): void {
    expect(polishSource($path))->not->toContain($byHand);
})->with([
    'count tabs radius of 10 by hand' => ['humetria/count-tabs.tsx', 'rounded-[10px]'],
    // A number typed in a field is a field (Input.md): 44 px high in radius-md, like InputGroup, not 48 px in the radius of an option.
    // Card.md: a card pads 24 px, on a phone too; the guide to install the app sits in the start of the portal.
    'install guide card in 16 px' => ['humetria/install-guide.tsx', 'card p-4'],
    'number stepper 48 px high' => ['humetria/number-stepper.tsx', 'min-h-12'],
    'number stepper in the radius of an option' => ['humetria/number-stepper.tsx', 'rounded-lg'],
    'group participation radius of 10 by hand' => ['engagement/cut-participation.tsx', 'rounded-[10px]'],
    'employee form note radius of 10 by hand' => ['organization/employee-form-fields.tsx', 'rounded-[10px]'],
    'Humi invitation radius of 10 by hand' => ['assistant/humi-invitation.tsx', 'rounded-[10px]'],
    'screenings confidential banner radius of 10 by hand' => ['results/confidential-banner.tsx', 'rounded-[10px]'],
    'referral told field radius of 10 by hand' => ['results/referral-told-field.tsx', 'rounded-[10px]'],
    'referral choices radius of 10 by hand' => ['results/referral-choices.tsx', 'rounded-[10px]'],
    'command palette radius of 14 by hand' => ['command-palette.tsx', 'rounded-[14px]'],
    'write question gap of 22' => ['write-question.tsx', 'gap-[22px]'],
    'attendance findings padding of 18' => ['attendance/report-findings.tsx', 'pt-[18px]'],
    'rejected offline mark padding of 18' => ['attendance/offline-rejected-item.tsx', 'px-[18px]'],
    'offline mark row padding of 18' => ['attendance/offline-mark-list-item.tsx', 'pr-[18px]'],
    'offline mark row padding of 15 left by the stripe' => ['attendance/offline-mark-list-item.tsx', 'pl-[15px]'],
    'attendance setup step padding of 18' => ['attendance/setup-step-card.tsx', 'p-[18px]'],
    'employee import instructions padding of 18' => ['organization/import-instructions.tsx', 'py-[18px]'],
    'union import instructions padding of 18' => ['organization/union-import-instructions.tsx', 'py-[18px]'],
    'employee import stats padding of 18' => ['organization/import-stats.tsx', 'py-[18px]'],
    'share delivery padding of 18' => ['disclosure/share-delivery.tsx', 'px-[18px]'],
    'share includes padding of 18' => ['disclosure/share-includes.tsx', 'px-[18px]'],
    'policy review gap of 18' => ['disclosure/policy-write-review.tsx', 'gap-[18px]'],
    'complaints channel footer padding of 18' => ['complaints/channel-settings-form.tsx', 'pt-[18px]'],
    'telework settings footer padding of 18' => ['telework/settings-form.tsx', 'pt-[18px]'],
    'telework aspirant footer padding of 18' => ['telework/register-aspirant-form.tsx', 'pt-[18px]'],
    'telework committee footer padding of 18' => ['telework/register-committee-form.tsx', 'pt-[18px]'],
    'telework document upload footer padding of 18' => ['telework/document-upload-form.tsx', 'pt-[18px]'],
    'group minimum footer padding of 18' => ['tenancy/group-minimum-form.tsx', 'pt-[18px]'],
    'supporting row gap of 18' => ['telework/supporting-row.tsx', 'gap-x-[18px]'],
    'training person row padding of 22' => ['telework/training-person-row.tsx', 'px-[22px]'],
    'route Humi card radius of 16' => ['humetria/route-humi-card.tsx', 'rounded-2xl'],
    'route Humi card padding of 22' => ['humetria/route-humi-card.tsx', 'p-[22px]'],
    'route inspection card padding of 22' => ['humetria/route-inspection-card.tsx', 'p-[22px]'],
    'route task padding of 18' => ['humetria/route-task.tsx', 'px-[18px]'],
    'route stage gap of 18' => ['humetria/route-stage.tsx', 'gap-[18px]'],
    'document preview gap of 18' => ['humetria/document-preview.tsx', 'gap-[18px]'],
    'document preview shadow on a card' => ['humetria/document-preview.tsx', 'shadow-float'],
    'screenings list padding of 18' => ['results/screenings-list.tsx', 'px-[18px]'],
    'report domains gap of 18' => ['results/report-domains.tsx', 'gap-x-[18px]'],
    'screening rule padding of 22' => ['results/screening-rule.tsx', 'px-[22px]'],
    'screened row padding of 18' => ['results/screened-row.tsx', 'px-[18px]'],
    'screened row stripe of 3' => ['results/screened-row.tsx', 'inset_3px'],
    'risk scale padding of 18' => ['results/risk-scale.tsx', 'py-[18px]'],
    'new version banner radius of 16' => ['humetria/new-version-banner.tsx', 'rounded-2xl'],
    'new version banner shadow out of the two levels' => ['humetria/new-version-banner.tsx', 'shadow-lg'],
    'evaluation center step padding of 22' => ['campaigns/evaluation-center-step.tsx', 'py-[22px]'],
    'evaluation guides step padding of 22' => ['campaigns/evaluation-guides-step.tsx', 'py-[22px]'],
    'evaluation guides step gap of 18' => ['campaigns/evaluation-guides-step.tsx', 'gap-[18px]'],
    'evaluation history title margin of 18' => ['campaigns/evaluation-history.tsx', 'mb-[18px]'],
    'evaluation history step padding of 18' => ['campaigns/evaluation-history.tsx', 'pb-[18px]'],
    'guide sizes padding of 18' => ['campaigns/guide-sizes.tsx', 'py-[18px]'],
    'progress card gap of 18' => ['campaigns/progress-card.tsx', 'gap-[18px]'],
    'survey intro gap of 22' => ['campaigns/survey/guide-intro.tsx', 'gap-[22px]'],
    'survey section instruction padding of 18' => ['campaigns/survey/survey-step.tsx', 'md:px-[18px]'],
    'trauma form footer padding of 18' => ['campaigns/trauma-form.tsx', 'pt-[18px]'],
    'trauma next steps padding of 22' => ['campaigns/trauma-next-steps.tsx', 'px-[22px]'],
    'campaign work center card padding of 22' => ['campaigns/work-center-card.tsx', 'p-[22px]'],
    'campaign work center card gap of 18' => ['campaigns/work-center-card.tsx', 'gap-[18px]'],
    'campaign work center figures padding of 18' => ['campaigns/work-center-card.tsx', 'pb-[18px]'],
    'demo request facts padding of 18' => ['demos/demo-request-detail.tsx', 'py-[18px]'],
    'seat assessment footer padding of 18' => ['seating/assessment-form.tsx', 'pt-[18px]'],
    'seat form footer padding of 18' => ['seating/seat-form.tsx', 'pt-[18px]'],
    'sector form footer padding of 18' => ['seating/sector-form.tsx', 'pt-[18px]'],
    'employee import page gap of 18' => ['../pages/organization/employee-import.tsx', 'gap-[18px]'],
    'delete account trigger painting an outline destructive by hand' => ['delete-user.tsx', 'hover:bg-destructive/10'],
]);

// Focus is a solid 2 px outline in ring, 2 px apart (design-system.md, «Espacio, forma y profundidad»), never a ring.
it('marks the focus of charts and history rows with the outline of the design system', function (string $path): void {
    expect(polishSource($path))
        ->not->toContain('ring-2')
        ->toContain('outline-2')
        ->toContain('outline-offset-2')
        ->toContain('outline-ring');
})->with([
    'humetria/bar-meter.tsx',
    'humetria/column-chart.tsx',
    'humetria/waterfall-chart.tsx',
    'engagement/pulse/signed-columns.tsx',
    'engagement/survey-history-row.tsx',
]);

// A transition that names no curve takes the strong ease-out of the theme (design-system.md, «Movimiento»), not
// Tailwind's own cubic-bezier(0.4, 0, 0.2, 1): every bare transition-colors or duration-100 reads as the DS curve.
it('gives every transition without a curve the ease-out of the design system', function (): void {
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    expect($css)
        ->toContain('--ease-out: cubic-bezier(0.23, 1, 0.32, 1);')
        // Through the token, so the curve is written once (MotionGrammarTest).
        ->toContain('--default-transition-timing-function: var(--ease-out);');
});

// Colour changes take 100-150 ms and no interface passes 300 ms (design-system.md, «Movimiento»).
it('keeps each transition within the durations of the design system', function (string $path, string $tooLong): void {
    expect(polishSource($path))->not->toContain($tooLong);
})->with([
    'QR window colour in 200 ms' => ['attendance/qr-viewfinder.tsx', 'duration-200'],
    'preview section colour in 200 ms' => ['humetria/preview-section.tsx', 'duration-200'],
    'arc meter in 700 ms' => ['humetria/arc-meter.tsx', 'duration-700'],
]);

// Lucide draws at 2 px unless told otherwise; the design system draws every icon at 1.75 px (design-system.md,
// «Iconografía»; componentes/Icon.md). The theme sets it once for every Lucide icon, so no icon sets its own.
it('draws every Lucide icon at the 1.75 px stroke of the design system', function (): void {
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    expect($css)->toMatch('/svg\.lucide\s*\{\s*stroke-width:\s*1\.75;\s*\}/');
});

// No Lucide icon (a component, `<Check strokeWidth={3} />`) sets its own stroke anywhere in the app: app.css draws them all
// at 1.75. A drawing of its own (a plain <svg>: the ring of the first steps, the arcs of a meter, Humi, a sparkline) is no
// icon and keeps the stroke that draws it.
it('sets the stroke of no Lucide icon by hand', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen((string) realpath(__DIR__.'/../../resources/js')) + 1);

        if (! str_starts_with($path, 'components/landing/') && ! str_starts_with($path, 'components/blog/')
            && preg_match('/<[A-Z]\w*(?:\s+[\w-]+(?:=(?:"[^"]*"|\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}))?)*\s+strokeWidth=/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('lets each icon take the stroke of the theme', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->not->toContain('strokeWidth');
})->with([
    'components/disclosure/poster-sheet.tsx',
    'components/disclosure/policy-write-review.tsx',
    'components/disclosure/matrix-cell.tsx',
    'components/complaints/poster-sheet.tsx',
    'components/complaints-public/receipt-card.tsx',
    'components/engagement/review-step.tsx',
    'components/campaigns/review-step.tsx',
    'components/ui/checkbox.tsx',
]);
