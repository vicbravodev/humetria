<?php

declare(strict_types=1);

/** @return array<string, string> token => #hex */
function themeTokens(string $selector): array
{
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    if (preg_match('/^'.preg_quote($selector, '/').'\s*\{(.*?)^\}/ms', $css, $block) !== 1) {
        return [];
    }

    preg_match_all('/--([\w-]+):\s*(#[0-9A-Fa-f]{6})/', $block[1], $matches);

    return array_combine($matches[1], $matches[2]);
}

function luminance(string $hex): float
{
    return array_sum(array_map(
        static function (int $channel, float $weight): float {
            $c = $channel / 255;

            return $weight * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
        },
        array_map('hexdec', str_split(ltrim($hex, '#'), 2)),
        [0.2126, 0.7152, 0.0722],
    ));
}

function contrastRatio(string $hexA, string $hexB): float
{
    [$light, $dark] = [max(luminance($hexA), luminance($hexB)), min(luminance($hexA), luminance($hexB))];

    return ($light + 0.05) / ($dark + 0.05);
}

dataset('themes', [':root', '.dark']);

it('defines the same 61 color tokens in light and dark', function (): void {
    expect(array_keys(themeTokens(':root')))->toHaveCount(61)
        ->toEqualCanonicalizing(array_keys(themeTokens('.dark')));
});

it('keeps text at 4.5:1 or more', function (string $theme, string $text, string $surface): void {
    $tokens = themeTokens($theme);
    expect(contrastRatio($tokens[$text], $tokens[$surface]))->toBeGreaterThanOrEqual(4.5);
})->with('themes')->with([
    ['foreground', 'background'], ['card-foreground', 'card'], ['popover-foreground', 'popover'],
    ['primary', 'background'], ['primary', 'card'], ['primary-foreground', 'primary'],
    ['secondary-foreground', 'secondary'], ['muted-foreground', 'background'], ['muted-foreground', 'card'],
    ['muted-foreground', 'muted'], ['accent-foreground', 'accent'], ['destructive', 'card'],
    ['destructive', 'background'], ['on-destructive', 'destructive'], ['sidebar-foreground', 'sidebar'],
    ['sidebar-primary-foreground', 'sidebar-primary'], ['sidebar-accent-foreground', 'sidebar-accent'],
    ['risk-nulo-fg', 'risk-nulo-bg'], ['risk-bajo-fg', 'risk-bajo-bg'], ['risk-medio-fg', 'risk-medio-bg'],
    ['risk-alto-fg', 'risk-alto-bg'], ['risk-muy-alto-fg', 'risk-muy-alto-bg'],
    ['warning-foreground', 'warning'], ['muted-foreground', 'sidebar'],
    ['foreground', 'band'], ['muted-foreground', 'band'], ['primary', 'band'],
    // Each family of tools has its color (the landing, the tool pages, the menu): as text on every surface and on its soft tint.
    ['family-compliance', 'background'], ['family-compliance', 'card'], ['family-compliance', 'band'], ['family-compliance', 'family-compliance-soft'],
    ['family-listening', 'background'], ['family-listening', 'card'], ['family-listening', 'band'], ['family-listening', 'family-listening-soft'],
    ['family-operations', 'background'], ['family-operations', 'card'], ['family-operations', 'band'], ['family-operations', 'family-operations-soft'],
    ['family-talent', 'background'], ['family-talent', 'card'], ['family-talent', 'band'], ['family-talent', 'family-talent-soft'],
]);

it('keeps control borders, focus and data marks at 3:1 or more', function (string $theme, string $mark, string $surface): void {
    $tokens = themeTokens($theme);
    expect(contrastRatio($tokens[$mark], $tokens[$surface]))->toBeGreaterThanOrEqual(3.0);
})->with('themes')->with([
    ['input', 'background'], ['input', 'card'], ['ring', 'background'], ['ring', 'card'],
    ['sidebar-ring', 'sidebar'], ['sidebar-primary', 'sidebar'],
    ['chart-1', 'card'], ['chart-2', 'card'], ['chart-3', 'card'], ['chart-4', 'card'], ['chart-5', 'card'],
    ['risk-nulo', 'card'], ['risk-bajo', 'card'], ['risk-medio', 'card'], ['risk-alto', 'card'], ['risk-muy-alto', 'card'],
    // A meter's fill stands out from its empty track (ArcMeter, bars).
    ['primary', 'track'],
]);

// The landing alternates its sections between the page and a band: the change has to read at a glance in both themes.
it('sets the landing bands apart from the page', function (string $theme): void {
    $tokens = themeTokens($theme);
    expect(contrastRatio($tokens['band'], $tokens['background']))->toBeGreaterThanOrEqual(1.1);
})->with('themes');

it('measures contrast like WCAG', function (): void {
    expect(round(contrastRatio('#0B7A6F', '#FFFFFF'), 2))->toBe(5.21)
        ->and(round(contrastRatio('#FFFFFF', '#000000'), 2))->toBe(21.0);
});

function humetriaComponent(string $name): string
{
    return (string) file_get_contents(__DIR__."/../../resources/js/components/humetria/{$name}.tsx");
}

// Nested radii: the inner one is the outer one less the border and the padding. The track takes radius-lg (10 px) from
// the scale; «Otros filtros» is a tab like the others (TAB), one gap tighter for its chevron.
it('rounds a tab 10 − 1 − 3 = 6 px inside its 10 px track', function (): void {
    expect(humetriaComponent('count-tabs'))
        ->toContain('rounded-lg border bg-muted p-[3px]')
        ->toContain('inline-flex h-[38px] shrink-0 items-center gap-2 rounded-sm')
        ->toContain("cn(TAB, 'gap-1')")
        ->not->toContain('items-center gap-2 rounded-lg')
        ->not->toContain('items-center gap-1 rounded-lg');
});

// NumberStepper is a 44 px field in radius-md, as InputGroup (PolishScaleTest): its buttons fill its height against the
// border and never round wider than the field.
it('rounds the stepper buttons no wider than its 8 px field', function (): void {
    expect(humetriaComponent('number-stepper'))
        ->toContain('flex h-11 items-center rounded-md border')
        ->toContain('grid h-full w-11 shrink-0 place-items-center rounded-md')
        ->not->toContain('place-items-center rounded-lg');
});

// Lucide draws 2 units on a 24 viewBox, so its stroke grew with the icon (1 px at 12, 3.33 at 40). The stroke stops scaling
// and the default is 1.75 px at any size (componentes/Icon.md); an explicit strokeWidth is then real pixels.
it('draws every Lucide icon with a 1.75 px stroke at any size', function (): void {
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    expect($css)
        ->toMatch('/\.lucide \*\s*\{\s*vector-effect: non-scaling-stroke;\s*\}/')
        ->toMatch("/\\.lucide\\[stroke-width='2'\\]\\s*\\{\\s*stroke-width: 1\\.75px;\\s*\\}/");
});

it('keeps each heavier check at the pixels it drew before its stroke stopped scaling', function (string $file, string $icon): void {
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$file}.tsx"))->toContain($icon);
})->with([
    // Width × size / 24: what each one rendered while the stroke scaled.
    // No icon takes a strokeWidth (PolishScaleTest: app.css draws every svg.lucide at 1.75): the heavier stroke is a utility.
    '40 px, 3 → 5 px' => ['attendance/qr-viewfinder', '<Check className="size-10 stroke-[5px]" />'],
    // The heavy checks at the head of a screen became ToneTile, which draws its icon at the stroke of the theme.
    '26 px check, now a ToneTile (disclosure)' => ['disclosure/policy-write-review', '<ToneTile icon={Check} tone="strong" size="lg" />'],
    '26 px check, now a ToneTile (telework)' => ['telework/write-review', '<ToneTile icon={Check} tone="strong" size="lg" />'],
    '18 px check, now a CircleCheck at the theme stroke' => ['telework/supporting-row', '<CircleCheck'],
    '24 px check, now a ToneTile' => ['complaints-public/receipt-card', '<ToneTile icon={Check} size="portal" />'],
]);

it('lets a check that drew 1.75 px or less take the default stroke', function (string $file): void {
    expect((string) file_get_contents(__DIR__."/../../resources/js/{$file}.tsx"))->not->toMatch('/<Check(Icon)?\\b[^>]*strokeWidth/');
})->with([
    'layouts/auth/auth-promises', 'components/ui/checkbox', 'components/disclosure/poster-sheet', 'components/disclosure/matrix-cell',
    'components/complaints/poster-sheet', 'components/campaigns/contact-channel-row',
    'components/engagement/review-step', 'components/campaigns/review-step',
]);

// Lucide's chevron fills 6 to 18 of 24: at 16 px its box leaves 4 px empty on each side, so the drawing sits ≈ 19 px from
// the edge while the text sits at 16. Pulled 4 px back, it sits ≈ 15 px, level with the text.
it('pulls the chevron at the end of a control back to the text edge', function (string $file, string $chevron): void {
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$file}.tsx"))->toContain($chevron);
})->with([
    'select' => ['ui/select', '<ChevronDownIcon className="-me-1 size-4" />'],
    'combobox' => ['humetria/combobox', 'className="-me-1 size-4 shrink-0 text-muted-foreground transition-transform duration-base"'],
    'count tabs, «Otros filtros»' => ['humetria/count-tabs', '<ChevronDown aria-hidden className="-me-1 size-4" />'],
]);

// vite.config.ts loads Figtree in 400, 500 and 600 only: a 700 would be faked by the browser (DESIGN.md, The One Family Rule).
it('never asks for a weight that is not loaded', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        if (preg_match('/\bfont-(bold|extrabold|black)\b/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([])
        ->and((string) file_get_contents(__DIR__.'/../../vite.config.ts'))->toContain('weights: [400, 500, 600]');
});

// One focus everywhere (DESIGN.md, Buttons): a solid 2 px outline in `ring`, 2 px away. A ring is a box-shadow that a
// forced-colors theme drops, and `focus:` shows it on a click too.
it('focuses everything with the solid outline, never a ring', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        foreach (file((string) $file) ?: [] as $number => $line) {
            $ring = preg_match('/(?:focus|focus-visible|focus-within):ring\b|ring-offset-/', $line) === 1;
            // outline-none sets the style to none, which the focus-visible outline then inherits.
            $cancelled = str_contains($line, 'outline-none') && str_contains($line, 'outline-2') && ! str_contains($line, 'outline-solid');

            if ($ring || $cancelled) {
                $offenders[] = $file->getFilename().':'.($number + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('outlines the OTP slot that takes the next digit like any focused control', function (): void {
    // The slot is a div the hidden input drives: never focused itself, so the outline goes on isActive, not focus-visible.
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/ui/input-otp.tsx'))
        ->toContain('isActive && "z-10 outline-2 outline-offset-2 outline-ring"')
        ->not->toContain('ring-1');
});

// One «disabled» (NN/g, heuristic 4): what cannot be used fades to 50 %, as Button does.
it('fades everything disabled to the same 50 %', function (): void {
    // Not a disabled look: the chosen answer of a Humi card stays solid once the others lock, and a whole settings form a
    // viewer can only read stays legible (90); the scores of a Ley Silla assessment the Comisión only reads stay solid (100).
    $exempt = ['humi-choices-card.tsx' => 'disabled:opacity-100', 'policy-form.tsx' => 'disabled:opacity-90', 'assessment-score-field.tsx' => 'disabled:opacity-100'];
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $name = $file->getFilename();
        preg_match_all('/disabled\S*:opacity-\d+|disabled: "[^"]*\bopacity-\d+/', (string) file_get_contents((string) $file), $matches);

        foreach ($matches[0] as $match) {
            if (! str_ends_with($match, 'opacity-50') && ($exempt[$name] ?? null) !== $match) {
                $offenders[] = "{$name}: {$match}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

// The chosen pill goes in 500 (DESIGN.md), but a pill is as wide as its text: the bolder text widened it and pushed the
// ones beside it. An invisible copy in 500 shares its grid column, so every pill is already as wide as its chosen self.
it('keeps a pill as wide when it is chosen', function (): void {
    // The chosen weight comes with the look of an option (lib/option-card), shared by PillChoice.
    expect(humetriaComponent('pill-choice'))
        ->toContain('optionCardClass(')
        ->toContain('<SteadyText text={option.label} weight="medium" />')
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/lib/option-card.ts'))->toContain('has-checked:font-medium');

    expect(humetriaComponent('steady-text'))
        ->toContain('data-label={text}')
        ->toContain('inline-grid after:invisible after:h-0 after:content-[attr(data-label)]')
        ->toContain("medium: 'after:font-medium'")
        ->toContain("semibold: 'after:font-semibold'");
});

// Chips of free width side by side widened when chosen and pushed the next ones: each holds its chosen width with SteadyText.
// The gender field and the 0 to 10 scale sit in equal grid columns, so a heavier weight there moves nothing.
// A chip drawn with OptionCard takes its chosen weight from lib/option-card.
it('keeps sibling chips as wide when one is chosen', function (string $file, string $weight, string $weightFrom): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$weightFrom))
        ->toContain('has-checked:font-'.$weight)
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/components/'.$file))
        ->toMatch('/<SteadyText\s+text=\{\w+\.label\}\s+weight="'.$weight.'"/');
})->with([
    'accident actions' => ['telework/accident-action-chips.tsx', 'medium', 'lib/option-card.ts'],
    'access level' => ['tenancy/level-control.tsx', 'medium', 'components/tenancy/level-control.tsx'],
]);

// WCAG 2.4.11 (C43): the document scrolls under fixed bars, so a focused control or a section a link jumps to stops clear
// of them. Each rule hangs off the bar it clears; the landing and the blog, without them, keep their own scroll-margin.
it('keeps what takes focus clear of the bars fixed over the page', function (): void {
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');
    $source = fn (string $file): string => (string) file_get_contents(__DIR__."/../../resources/js/components/{$file}.tsx");

    expect($css)
        ->toMatch("/html:has\\(\\[data-slot='app-topbar'\\]\\)\\s*\\{\\s*scroll-padding-top: 4rem;\\s*scroll-padding-bottom: var\\(--tab-bar-clearance\\);/")
        ->toMatch("/html:has\\(\\[data-slot='worker-tab-bar'\\]\\)\\s*\\{\\s*scroll-padding-bottom: var\\(--tab-bar-clearance\\);/")
        ->toMatch("/html:has\\(\\[data-slot='portal-actions'\\]\\)\\s*\\{\\s*scroll-padding-bottom: 8rem;/")
        ->and($source('app-sidebar-header'))->toContain('data-slot="app-topbar"')
        ->and($source('worker-access/portal-tab-bar'))->toContain('data-slot="worker-tab-bar"')
        ->and($source('person-frame'))->toContain('data-slot="portal-actions"');
});

// The padding already clears the 64 px top bar: a section's own scroll-margin only adds what sits below it.
it('lets a section in the panel add to its scroll-margin only what the top bar does not cover', function (string $file, string $margin): void {
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$file}.tsx"))->toContain($margin);
})->with([
    'attendance centers (was 80 for the bar plus 16)' => ['attendance/centers-zones', 'flex scroll-mt-4 flex-col gap-4'],
    'compensation part (section tabs 48 plus 16)' => ['compensation/report-part', "'flex scroll-mt-16 flex-col gap-5'"],
    'compensation verdict (section tabs 48 plus 16)' => ['compensation/report-verdict', 'flex scroll-mt-16 break-inside-avoid'],
    'results section (160 in the panel as before)' => ['results/report-section', "'flex scroll-mt-24 flex-col gap-6'"],
]);

// The help and «(opcional)» live outside the field, where they do not vanish on typing (auditoria-ui-ux.md, §6): the hint
// under the control, joined with the error in aria-describedby; «(opcional)» beside the label, in muted text.
it('gives a form field its hint and its optional mark outside the control', function (): void {
    $field = (string) file_get_contents(__DIR__.'/../../resources/js/components/form-field.tsx');

    expect($field)
        ->toContain('hint?: string')
        ->toContain('optional?: boolean')
        ->toMatch('/<p\s+id=\{hintId\}\s+className="text-caption text-muted-foreground"/')
        ->toContain("'aria-describedby': describedBy")
        ->toContain('<Label htmlFor={id} optional={optional}>')
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/components/ui/label.tsx'))
        ->toMatch('/<span className="font-normal text-muted-foreground">\s*\{\' \'\}\s*\(opcional\)\s*<\/span>/');
});

// A field marks itself optional with the shared mark (ui/label.tsx): `optional` on Label or FormField, or OptionalMark
// beside a legend or a title that names a field. «(opcional)» written by hand is not muted and reads apart from the rest
// of the forms; the mark keeps the space before it, so the label still reads «Nota (opcional)».
it('never writes «(opcional)» by hand: the shared mark says it', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        if (str_ends_with((string) $file, '.tsx') && ! str_ends_with((string) $file, '/components/ui/label.tsx')
            && preg_match('/\(opcional[),]/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

// «Opcional» as a placeholder disappears on typing and is not read as part of the label: it goes beside the label.
it('never says a field is optional in its placeholder', function (): void {
    $offenders = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/js'));

    foreach ($files as $file) {
        if (str_ends_with((string) $file, '.tsx')
            && preg_match('/placeholder="[^"]*\b[Oo]pcional/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = basename((string) $file);
        }
    }

    expect($offenders)->toBe([]);
});

// A field's error does not rest on color alone (WCAG 1.4.1): a 16 px alert icon goes before the message, hidden from a
// screen reader (the message says it all) and centred on the first line of its 20 px leading.
it('puts an alert icon before the message of a field error', function (): void {
    expect(humetriaComponent('input-error'))
        ->toContain('<CircleAlert')
        ->toContain('aria-hidden')
        ->toContain('mt-0.5 size-4 shrink-0')
        ->toContain('flex items-start gap-1.5');
});

// 1240 px is where a page's side column drops under its content: a named breakpoint (`wide:`, --breakpoint-wide in
// app.css), never a loose `min-[1240px]` that drifts from the others (decisiones.md, «Acabado fino y movimiento»).
it('breaks at 1240 px only through the named wide breakpoint', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        if (preg_match('/(?:min|max)-\[124[01]px\]/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([])
        ->and((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))->toContain('--breakpoint-wide: 77.5rem;');
});

// Capitals read crowded at their natural spacing: they always go through the `caps` utility (uppercase with +0.06 em),
// never a bare `uppercase` with a tracking chosen on the spot. `first-letter:uppercase` only capitalizes a sentence.
// A table's headers are in capitals, as DESIGN.md says (Caption).
it('writes capitals only with the caps utility, table headers included', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $source = preg_replace('/first-letter:uppercase/', '', (string) file_get_contents((string) $file));

        if (preg_match('/\buppercase\b/', (string) $source) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    preg_match('/function TableHead\b[\s\S]*?className=\{cn\(\s*"([^"]*)"/', (string) file_get_contents(__DIR__.'/../../resources/js/components/ui/table.tsx'), $head);

    expect($offenders)->toBe([])
        ->and((string) file_get_contents(__DIR__.'/../../resources/css/app.css'))
        ->toMatch('/@utility caps \{\s*text-transform: uppercase;\s*letter-spacing: 0\.06em;\s*\}/')
        ->and(explode(' ', $head[1] ?? ''))->toContain('caps');
});

// Space keeps to the 4 px grid (decisiones.md, «Acabado fino y movimiento»): 18 px folds to 16 or 20 and 22 px to 24, in
// any spelling (`p-[22px]`, `gap-4.5`, `p-5.5`). The 15, 11 and 9 px that make up for a 2 px chosen border stay, as does
// the one value that centres something rather than spacing it.
const SPACING_OFF_GRID_ALLOWED = [
    // The submenu's guide hangs from the middle of its parent's 20 px icon, at 12 px of padding: 12 + 10.
    'components/ui/sidebar.tsx' => ['ml-[22px]'],
];

it('keeps spacing on the 4 px grid', function (): void {
    $offenders = [];
    $root = realpath(__DIR__.'/../../resources/js');

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file->getRealPath(), strlen((string) $root) + 1);
        preg_match_all('/(?<![\w-])-?(?:p[xytrblse]?|m[xytrblse]?|gap(?:-[xy])?|space-[xy])-(?:\[(?:18|22)px\]|4\.5|5\.5)(?![\w.\]-])/', (string) file_get_contents((string) $file), $matches);

        foreach (array_diff($matches[0], SPACING_OFF_GRID_ALLOWED[$path] ?? []) as $match) {
            $offenders[] = "{$path}: {$match}";
        }
    }

    expect($offenders)->toBe([]);
});

// The portal's sheet is titled as a dialog is (DialogTitle, «Title» in DESIGN.md): the same size, line, weight and tracking,
// so a phone and a computer read the same heading.
// A side panel's title is h2, 24/32 (DesignTokensOnlyTest): the dialog of a tablet or a computer takes the same.
it('titles the sheet of the portal with the dialog title', function (): void {
    expect(humetriaComponent('phone-sheet'))
        ->toContain('<SheetTitle className="text-2xl">')
        ->not->toContain('leading-[30px]')
        ->and(humetriaComponent('bottom-sheet'))->toContain('<DialogTitle className="text-2xl font-semibold">');
});
