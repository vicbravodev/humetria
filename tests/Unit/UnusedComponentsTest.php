<?php

declare(strict_types=1);

/*
 * A component nobody imports is a piece without use (docs/design-system/auditoria-2026-11-26.md, Ola 5): it drifts from
 * the design system unseen and reads as one more way to build a screen. Every component outside the generated shadcn
 * folder (components/ui) is imported by some page, layout or component.
 */

it('keeps no component that nobody imports', function (): void {
    $root = realpath(__DIR__.'/../../resources/js');
    $sources = [];
    $components = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) $root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! $file instanceof SplFileInfo || ! in_array($file->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        $relative = substr($file->getPathname(), strlen((string) $root) + 1);
        $sources[$relative] = (string) file_get_contents($file->getPathname());

        if (str_starts_with($relative, 'components/') && ! str_starts_with($relative, 'components/ui/') && $file->getExtension() === 'tsx') {
            $components[] = $relative;
        }
    }

    $unused = array_values(array_filter($components, function (string $component) use ($sources): bool {
        $module = '@/'.substr($component, 0, -strlen('.tsx'));

        foreach ($sources as $path => $source) {
            if ($path !== $component && (str_contains($source, "'{$module}'") || str_contains($source, "\"{$module}\""))) {
                return false;
            }
        }

        return true;
    }));

    expect($unused)->toBe([]);
});
