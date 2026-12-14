<?php

declare(strict_types=1);

use App\Modules\Tenancy\Enums\Module;

/**
 * The files outside Tenancy that may read `->blocked` of a company directly, each with its reason: a tool that is no module.
 * Everything else asks `->stopped('module')`, which is blocked or without that module.
 */
const MAY_READ_BLOCKED = [
    'app/Modules/Compensation/Http/Controllers/SharedReportController.php' => 'the CCT calculator is the union\'s and every company\'s: it is no module',
    'app/Modules/FirstSteps/Support/CompanyFirstSteps.php' => 'the first steps guide every owner through the platform: they are no module, only a blocked company loses them',
    'app/Modules/Demos/Support/DemoDoor.php' => 'the demo room\'s door lets visitors into the whole demo company, its personal portal included: it is no module',
    'app/Modules/WorkerAccess/Jobs/SendWorkerInvitation.php' => 'the person\'s identity is every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/Notifications/Jobs/DeliverPush.php' => 'a notice goes to the person\'s own phone, whichever tool raised it: it is no module, only a blocked company loses it',
    'app/Modules/Notifications/Jobs/DeliverAppPush.php' => 'the same notice to the installed app: it is no module, only a blocked company loses it',
    'app/Modules/WorkerAccess/Jobs/SendRequestedLink.php' => 'the person\'s identity is every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/WorkerAccess/Support/KeySignIn.php' => 'the remembered person is part of their identity, every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/WorkerAccess/Support/AppInvitations.php' => 'the person\'s identity is every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/WorkerAccess/Support/WorkerSessionStore.php' => 'the person\'s identity is every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/Organization/Support/PublicSignupLinks.php' => 'the signup links feed the employee directory, every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/Organization/Actions/SendSignupDigests.php' => 'the digest of signup requests is the employee directory\'s, every company\'s: it is no module, only a blocked company loses it',
    'app/Modules/Surveys/Support/SendingStop.php' => 'it does ask about the module, through CompanyModules::enabled: stopped() reads a company with no plan as unrestricted, and custom surveys are only had by grant',
];

/** @return list<string> */
function moduleSourceFiles(): array
{
    $root = dirname(__DIR__, 2).'/';
    $files = [];

    foreach (glob($root.'app/Modules/*', GLOB_ONLYDIR) ?: [] as $module) {
        if (basename($module) === 'Tenancy') {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = substr($file->getPathname(), strlen($root));
            }
        }
    }

    sort($files);

    return $files;
}

it('makes every portal, device and job ask whether the company has the module, not only whether it is blocked', function (): void {
    $root = dirname(__DIR__, 2).'/';
    $reading = array_values(array_filter(
        moduleSourceFiles(),
        fn (string $file): bool => ! array_key_exists($file, MAY_READ_BLOCKED) && preg_match('/->blocked\b/', (string) file_get_contents($root.$file)) === 1,
    ));

    expect($reading)->toBe([]);
});

it('only asks about modules that exist', function (): void {
    $root = dirname(__DIR__, 2).'/';
    $known = array_map(fn (Module $module): string => $module->value, Module::cases());
    $asked = [];

    foreach (moduleSourceFiles() as $file) {
        preg_match_all("/->(?:stopped|allows)\('([^']*)'\)/", (string) file_get_contents($root.$file), $matches);
        $asked = [...$asked, ...$matches[1]];
    }

    expect($asked)->not->toBeEmpty()->and(array_values(array_diff(array_unique($asked), $known)))->toBe([]);
});
