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

it('styles the dialog as Dialog.md requires', function (): void {
    expect(uiComponent('dialog'))
        ->toContain('bg-black/48')
        ->toContain('bg-popover')
        ->toContain('rounded-xl')
        ->not->toContain('bg-black/80')
        ->not->toContain('focus:ring-2');
});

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
        ->toContain('data-[state=open]:zoom-in-96')
        ->toContain('data-[state=open]:duration-200')
        ->toContain('data-[state=closed]:duration-150')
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
        ->toContain('data-[state=open]:duration-300')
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
