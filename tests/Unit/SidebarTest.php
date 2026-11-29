<?php

declare(strict_types=1);

/*
 * The sidebar as docs/design-system/componentes/Sidebar.md draws it: the parts of components/ui/sidebar.tsx and the app's
 * own pieces around them speak the tokens of the design system, not a size, a radius or a hover of their own.
 */

function sidebarSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/'.$path);
}

// Caption carries its own 500 and 0.02em (tokens.json): nothing written next to it.
it('labels a group in caption, not 13 px by hand', function (): void {
    expect(sidebarSource('components/ui/sidebar.tsx'))
        ->not->toContain('text-[13px]')
        ->not->toContain('text-caption font-medium')
        ->toContain('text-caption uppercase');
});

it('hovers every row in secondary, an open parent too', function (): void {
    expect(sidebarSource('components/ui/sidebar.tsx'))->not->toContain('data-[state=open]:hover:bg-sidebar-accent');
});

it('keeps no part the app does not use, with a ring focus or a linear ease', function (string $part): void {
    expect(sidebarSource('components/ui/sidebar.tsx'))->not->toContain("function {$part}(");
})->with(['SidebarRail', 'SidebarGroupAction', 'SidebarMenuAction', 'SidebarInput', 'SidebarSeparator', 'SidebarGroupContent', 'SidebarMenuSkeleton']);

it('counts the pending items of a submenu in primary on accent, as SidebarMenuBadge does', function (): void {
    expect(sidebarSource('components/nav-submenu.tsx'))
        ->not->toContain('bg-sidebar-accent')
        ->toContain("counterClass('accent'");
});

// One counter for the sidebar and the tabs (design-system.md, «Tipografía»: a counter in caption): a row, the parent of a
// submenu, a folded family and a tab of CountTabs draw it with lib/counter, not with a pill copied in each.
it('draws every counter with the one of lib/counter', function (string $path): void {
    expect(sidebarSource($path))->toContain('counterClass(');
})->with(['components/ui/sidebar.tsx', 'components/nav-submenu.tsx', 'components/nav-group.tsx', 'components/humetria/count-tabs.tsx']);

it('writes the look of a counter only in lib/counter', function (): void {
    $copies = [];

    foreach (frontendSourceFiles() as $file) {
        if (preg_match('/rounded-full[^"\'\n]*px-\[7px\]|px-\[7px\][^"\'\n]*text-caption/', (string) file_get_contents((string) $file)) === 1) {
            $copies[] = $file->getFilename();
        }
    }

    expect($copies)->toBe([]);
});

it('rounds the company card with the option radius token', function (): void {
    expect(sidebarSource('components/tenant-switcher.tsx'))
        ->not->toContain('rounded-[10px]')
        ->toContain('rounded-lg');
});
