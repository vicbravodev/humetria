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

it('labels a group in caption, not 13 px by hand', function (): void {
    expect(sidebarSource('components/ui/sidebar.tsx'))
        ->not->toContain('text-[13px]')
        ->toContain('text-caption font-medium tracking-[0.02em] uppercase');
});

it('hovers every row in secondary, an open parent too', function (): void {
    expect(sidebarSource('components/ui/sidebar.tsx'))->not->toContain('data-[state=open]:hover:bg-sidebar-accent');
});

it('keeps no part the app does not use, with a ring focus or a linear ease', function (string $part): void {
    expect(sidebarSource('components/ui/sidebar.tsx'))->not->toContain("function {$part}(");
})->with(['SidebarRail', 'SidebarGroupAction', 'SidebarMenuAction', 'SidebarInput', 'SidebarSeparator', 'SidebarGroupContent', 'SidebarMenuSkeleton']);

it('counts the pending items of a submenu in primary on accent, as SidebarMenuBadge does', function (): void {
    expect(sidebarSource('components/nav-submenu.tsx'))
        ->not->toContain('bg-sidebar-accent px-[7px]')
        ->toContain('bg-accent')
        ->toContain('text-primary');
});

it('rounds the company card with the option radius token', function (): void {
    expect(sidebarSource('components/tenant-switcher.tsx'))
        ->not->toContain('rounded-[10px]')
        ->toContain('rounded-lg');
});
