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
    'password section title in 18/26' => ['components/settings/update-password-form.tsx', 'text-lg leading-[26px]'],
    'profile gap of 22' => ['components/settings/profile-form.tsx', 'gap-[22px]'],
    'profile footer of 18' => ['components/settings/profile-form.tsx', 'pt-[18px]'],
    'settings card of 20 and 28' => ['layouts/settings/layout.tsx', 'p-5 md:p-7'],
    'danger zone of 18' => ['components/delete-user.tsx', 'py-[18px]'],
    'recovery codes in 700' => ['components/two-factor/recovery-codes-list.tsx', 'font-bold'],
    'three dots while registering a key' => ['components/passkeys/passkey-register.tsx', "'Registrando...'"],
]);

it('draws the icon of the two-factor dialog with IconTile, not the starter kit grid with its shadow', function (): void {
    expect(frameSource('components/two-factor/two-factor-setup-modal.tsx'))
        ->toContain('<IconTile')
        ->not->toContain('GridScanIcon');
});
